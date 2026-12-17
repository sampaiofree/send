<?php

namespace App\Filament\Resources;

use App\Actions\Assets\SaveAsset;
use App\Enums\AssetStatus;
use App\Enums\SpecificationType;
use App\Filament\Resources\AssetResource\Pages\CreateAsset;
use App\Filament\Resources\AssetResource\Pages\EditAsset;
use App\Filament\Resources\AssetResource\Pages\ListAssets;
use App\Filament\Resources\AssetResource\Pages\ViewAsset;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\AssetTypeVersion;
use App\Models\Customer;
use App\Models\CustomerLocation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;

class AssetResource extends Resource
{
    protected static ?string $model = Asset::class;

    protected static ?string $slug = 'assets';

    protected static ?string $modelLabel = 'equipamento';

    protected static ?string $pluralModelLabel = 'Equipamentos e Instrumentos';

    protected static ?string $navigationLabel = 'Equipamentos e Instrumentos';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static ?string $recordTitleAttribute = 'internal_code';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identificação')->schema([
                TextEntry::make('internal_code')->label('Identificação interna')->state(fn (?Asset $record) => $record?->internal_code ?? 'Gerada ao salvar'),
                Select::make('status')->label('Situação')->options(AssetStatus::class)->default(AssetStatus::Active->value)->required()->disabledOn('edit')->helperText(fn (?Asset $record) => $record ? 'Altere a situação nas ações do equipamento.' : null),
                Select::make('customer_id')->label('Cliente')->required()->searchable()->live()
                    ->options(fn (?Asset $record) => Customer::query()->where(fn (Builder $query) => $query->where('active', true)->when($record, fn (Builder $query) => $query->orWhereKey($record->customer_id)))->orderBy('legal_name')->pluck('legal_name', 'id'))
                    ->afterStateUpdated(function (Set $set): void {
                        $set('customer_location_id', null);
                        $set('confirm_duplicates', false);
                    }),
                Select::make('asset_type_id')->label('Tipo de equipamento')->required()->searchable()->live()
                    ->options(fn (?Asset $record) => AssetType::query()->where(fn (Builder $query) => $query->where('active', true)->when($record, fn (Builder $query) => $query->orWhereKey($record->asset_type_id)))->orderBy('name')->pluck('name', 'id'))
                    ->helperText(fn (?Asset $record) => $record ? 'A troca de tipo substitui os campos técnicos do cadastro após sua confirmação.' : null)
                    ->afterStateUpdated(fn (Set $set, Get $get, ?Asset $record) => self::selectType($set, $get, $record)),
                Hidden::make('asset_type_version_id'),
                Checkbox::make('confirm_type_change')->label('Confirmo a troca do tipo e a substituição dos campos técnicos.')->default(false)
                    ->visible(fn (Get $get, ?Asset $record) => $record && filled($get('asset_type_id')) && (int) $get('asset_type_id') !== $record->asset_type_id)->columnSpanFull(),
                TextInput::make('name')->label('Nome ou descrição')->maxLength(255)->columnSpanFull(),
                TextInput::make('tag')->label('TAG')->maxLength(120)->live(onBlur: true)->afterStateUpdated(fn (Set $set) => $set('confirm_duplicates', false)),
                TextInput::make('serial_number')->label('Número de série')->maxLength(120)->live(onBlur: true)->afterStateUpdated(fn (Set $set) => $set('confirm_duplicates', false)),
                Callout::make('Possíveis equipamentos duplicados')->warning()->extraAttributes(['role' => 'alert'])
                    ->description(fn (Get $get, ?Asset $record) => new HtmlString(view('filament.assets.duplicates', ['matches' => self::duplicates($get, $record)])->render()))
                    ->visible(fn (Get $get, ?Asset $record) => self::duplicates($get, $record)->isNotEmpty())->columnSpanFull(),
                Checkbox::make('confirm_duplicates')->label('Conferi as coincidências e desejo salvar este equipamento.')->default(false)
                    ->visible(fn (Get $get, ?Asset $record) => self::duplicates($get, $record)->isNotEmpty())->columnSpanFull(),
                TextInput::make('manufacturer')->label('Fabricante')->maxLength(160),
                TextInput::make('model')->label('Modelo')->maxLength(160),
            ])->columns(2)->columnSpanFull(),
            Section::make('Localização')->schema([
                Select::make('customer_location_id')->label('Endereço ou instalação')->searchable()
                    ->options(fn (Get $get, ?Asset $record) => CustomerLocation::query()->where('customer_id', $get('customer_id'))
                        ->where(fn (Builder $query) => $query->where('active', true)->when($record, fn (Builder $query) => $query->orWhereKey($record->customer_location_id)))
                        ->orderBy('name')->pluck('name', 'id')),
                TextInput::make('location_detail')->label('Detalhamento da localização')->maxLength(255),
            ])->columns(2)->columnSpanFull(),
            Section::make('Especificações técnicas')->key('technicalFields')
                ->description(fn (Get $get) => self::version($get) ? 'Versão '.self::version($get)->version_no.' dos campos técnicos' : 'Selecione o tipo de equipamento para carregar os campos.')
                ->schema(fn (Get $get) => self::technicalFields(self::version($get)?->schema['fields'] ?? []))
                ->headerActions([
                    Action::make('reloadSchema')->label('Atualizar campos')->icon('heroicon-o-arrow-path')
                        ->visible(fn (Get $get, ?Asset $record) => self::schemaIsStale($get, $record))
                        ->requiresConfirmation()
                        ->modalHeading('Carregar versão atual dos campos técnicos')
                        ->modalDescription('Os valores de campos sem alterações serão mantidos. Copie os demais antes de continuar e revise os campos atualizados.')
                        ->modalSubmitActionLabel('Atualizar campos')
                        ->action(function (Set $set, Get $get): void {
                            $previous = self::version($get);
                            $current = AssetType::query()->findOrFail($get('asset_type_id'))->currentVersion;
                            $oldFields = array_column($previous?->schema['fields'] ?? [], null, 'key');
                            $retained = [];
                            foreach ($current->schema['fields'] as $field) {
                                $key = $field['key'];
                                if (($oldFields[$key] ?? null) === $field) {
                                    $retained[$key] = $get('specifications.'.$key);
                                }
                            }
                            $set('asset_type_version_id', $current->id);
                            $set('specifications', $retained);
                        }),
                ])->columns(2)->columnSpanFull(),
            Section::make('Observações')->schema([
                Textarea::make('notes')->label('Observações')->hiddenLabel()->rows(3)->maxLength(10000),
            ])->columnSpanFull(),
        ]);
    }

    private static function selectType(Set $set, Get $get, ?Asset $record): void
    {
        $type = AssetType::query()->find($get('asset_type_id'));
        $originalType = $record && $record->asset_type_id === $type?->id;
        $set('asset_type_version_id', $originalType ? $record->asset_type_version_id : $type?->current_version_id);
        $set('specifications', $originalType ? self::formSpecifications($record->specifications) : []);
        $set('confirm_type_change', false);
    }

    public static function formSpecifications(array $values): array
    {
        return array_map(fn ($value) => is_bool($value) ? ($value ? '1' : '0') : $value, $values);
    }

    private static function version(Get $get): ?AssetTypeVersion
    {
        $type = $get('asset_type_id');
        $version = $get('asset_type_version_id');
        if (! is_numeric($type) || ! is_numeric($version)) {
            return null;
        }

        return AssetTypeVersion::query()->where('asset_type_id', $type)->find($version);
    }

    private static function schemaIsStale(Get $get, ?Asset $record): bool
    {
        $type = AssetType::query()->find($get('asset_type_id'));

        return $type && $type->id !== $record?->asset_type_id && $type->current_version_id !== (int) $get('asset_type_version_id');
    }

    private static function technicalFields(array $fields): array
    {
        $components = [];
        foreach ($fields as $field) {
            $name = 'specifications.'.$field['key'];
            $component = match (SpecificationType::from($field['type'])) {
                SpecificationType::Date => DatePicker::make($name),
                SpecificationType::Integer => TextInput::make($name)->inputMode('numeric')->suffix($field['unit'] ?? null),
                SpecificationType::Decimal => TextInput::make($name)->inputMode('decimal')->suffix($field['unit'] ?? null),
                SpecificationType::Boolean => Select::make($name)->options(['1' => 'Sim', '0' => 'Não']),
                SpecificationType::Select => Select::make($name)->options(array_combine($field['options'], $field['options'])),
                SpecificationType::Text => TextInput::make($name)->maxLength($field['max_length'] ?? 10000),
            };
            $components[] = $component->label($field['label'])->required($field['required']);
        }

        return $components;
    }

    private static function duplicates(Get $get, ?Asset $record): Collection
    {
        Gate::authorize('viewAny', Asset::class);
        $customer = $get('customer_id');
        $tag = $get('tag');
        $serial = $get('serial_number');
        if (! is_numeric($customer) || (! is_string($tag) && ! is_string($serial))) {
            return collect();
        }

        return Asset::query()->possibleDuplicates((int) $customer, is_string($tag) ? $tag : null, is_string($serial) ? $serial : null, $record?->id)
            ->orderBy('internal_code')->get();
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identificação')->schema([
                TextEntry::make('internal_code')->label('Identificação interna')->copyable(),
                TextEntry::make('status')->label('Situação')->badge(),
                TextEntry::make('customer.legal_name')->label('Cliente'),
                TextEntry::make('assetType.name')->label('Tipo'),
                TextEntry::make('name')->label('Nome ou descrição')->placeholder('—'),
                TextEntry::make('tag')->label('TAG')->placeholder('—'),
                TextEntry::make('serial_number')->label('Número de série')->placeholder('—'),
                TextEntry::make('manufacturer')->label('Fabricante')->placeholder('—'),
                TextEntry::make('model')->label('Modelo')->placeholder('—'),
            ])->columns(3)->columnSpanFull(),
            Section::make('Localização')->schema([
                TextEntry::make('location.name')->label('Endereço ou instalação')->placeholder('—'),
                TextEntry::make('location_detail')->label('Detalhamento da localização')->placeholder('—'),
            ])->columns(2)->columnSpanFull(),
            Section::make('Especificações técnicas')
                ->description(fn (Asset $record) => 'Versão '.$record->schemaVersion->version_no.' dos campos técnicos')
                ->schema(fn (Asset $record) => array_map(function (array $field) use ($record) {
                    $value = $record->specifications[$field['key']] ?? null;
                    if (is_bool($value)) {
                        $value = $value ? 'Sim' : 'Não';
                    }

                    return TextEntry::make('specifications.'.$field['key'])->label($field['label'])
                        ->state($value)->suffix(isset($field['unit']) ? ' '.$field['unit'] : null)->placeholder('—');
                }, $record->schemaVersion->schema['fields']))->columns(3)->columnSpanFull(),
            Section::make('Observações')->schema([
                TextEntry::make('notes')->hiddenLabel()->placeholder('—'),
            ])->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'assetType', 'location']))
            ->columns([
                TextColumn::make('internal_code')->label('Identificação')->searchable(['internal_code', 'tag', 'serial_number'])->sortable()
                    ->description(fn (Asset $record) => implode(' · ', array_filter([$record->tag, $record->serial_number], fn ($value) => filled($value))))->wrap()->visibleFrom('md'),
                TextColumn::make('name')->label('Equipamento')->state(fn (Asset $record) => filled($record->name) ? $record->name : $record->assetType->name)
                    ->searchable()->sortable()->wrap()
                    ->description(fn (Asset $record) => view('filament.assets.mobile-description', ['record' => $record])),
                TextColumn::make('customer.legal_name')->label('Cliente')->searchable()->sortable()->wrap()->visibleFrom('md'),
                TextColumn::make('assetType.name')->label('Tipo')->sortable()->wrap()->visibleFrom('lg'),
                TextColumn::make('location.name')->label('Localização')->placeholder('—')->sortable()->wrap()->visibleFrom('xl')
                    ->description(fn (Asset $record) => $record->location_detail),
                TextColumn::make('status')->label('Situação')->badge()->sortable(),
            ])
            ->searchPlaceholder('TAG, série, código')->searchDebounce('400ms')
            ->filters([
                SelectFilter::make('customer_id')->label('Cliente')->options(fn () => Customer::query()->orderBy('legal_name')->pluck('legal_name', 'id'))->searchable(),
                SelectFilter::make('asset_type_id')->label('Tipo')->options(fn () => AssetType::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
                SelectFilter::make('customer_location_id')->label('Localização')->options(fn () => CustomerLocation::query()->with('customer')->orderBy('name')->get()->mapWithKeys(fn (CustomerLocation $location) => [$location->id => $location->name.' · '.$location->customer->legal_name]))->searchable(),
                SelectFilter::make('status')->label('Situação')->options(AssetStatus::class),
            ])->defaultSort('internal_code', 'desc')->paginated([10, 25, 50])->defaultPaginationPageOption(25)
            ->enforcePaginationPageOptions()->loadingSkeleton()
            ->emptyStateHeading('Nenhum equipamento encontrado')
            ->emptyStateDescription('Cadastre um equipamento ou altere os filtros da busca.')
            ->recordUrl(fn (Asset $record) => self::getUrl('view', ['record' => $record]))
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()->label('Abrir')->authorize(fn (Asset $record) => Gate::allows('view', $record))->url(fn (Asset $record) => self::getUrl('view', ['record' => $record])),
                    EditAction::make()->label('Editar')->authorize(fn (Asset $record) => Gate::allows('update', $record))->url(fn (Asset $record) => self::getUrl('edit', ['record' => $record])),
                    ...self::statusActions(),
                ]),
            ]);
    }

    public static function statusActions(): array
    {
        return array_map(fn (AssetStatus $status) => Action::make('status_'.$status->value)
            ->label(match ($status) {
                AssetStatus::Active => 'Ativar',
                AssetStatus::Inactive => 'Desativar',
                AssetStatus::OutOfService => 'Marcar fora de serviço',
            })
            ->authorize(fn (Asset $record) => Gate::allows('update', $record))
            ->visible(fn (Asset $record) => $record->status !== $status)
            ->color($status === AssetStatus::Active ? 'primary' : 'danger')
            ->requiresConfirmation()
            ->modalHeading('Alterar situação para '.$status->getLabel())
            ->modalDescription('A situação do equipamento será atualizada. Seu cadastro e histórico permanecerão disponíveis.')
            ->modalSubmitActionLabel('Confirmar alteração')
            ->action(function (Asset $record, SaveAsset $save) use ($status): void {
                $save->changeStatus(Filament::auth()->user(), $record, $status);
                $record->refresh();
                Notification::make()->success()->title('Situação atualizada')->send();
            }), AssetStatus::cases());
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAssets::route('/'),
            'create' => CreateAsset::route('/create'),
            'view' => ViewAsset::route('/{record}'),
            'edit' => EditAsset::route('/{record}/edit'),
        ];
    }
}
