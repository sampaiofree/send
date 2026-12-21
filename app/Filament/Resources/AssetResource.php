<?php

namespace App\Filament\Resources;

use App\Actions\Assets\SaveAsset;
use App\Actions\Locations\ManageLocationCatalog;
use App\Enums\AssetStatus;
use App\Enums\PermissionKey;
use App\Enums\SpecificationType;
use App\Filament\Resources\AssetResource\Pages\CreateAsset;
use App\Filament\Resources\AssetResource\Pages\EditAsset;
use App\Filament\Resources\AssetResource\Pages\EditAssetSpecifications;
use App\Filament\Resources\AssetResource\Pages\ListAssets;
use App\Filament\Resources\AssetResource\Pages\ViewAsset;
use App\Filament\Support\FormErrors;
use App\Filament\Support\OptionalSection;
use App\Filament\Support\Progressive;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\CustomerLocation;
use App\Models\SectorCatalog;
use App\Services\Interventions\CurrentDueDateQuery;
use App\Services\Interventions\DueDateFilter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class AssetResource extends Resource
{
    protected static ?string $model = Asset::class;

    protected static ?string $slug = 'assets';

    protected static ?string $modelLabel = 'equipamento';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Equipamentos e Instrumentos';

    protected static ?string $navigationLabel = 'Equipamentos e Instrumentos';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static ?string $recordTitleAttribute = 'internal_code';

    public static function form(Schema $schema): Schema
    {
        return self::basicForm($schema);
    }

    public static function basicForm(Schema $schema, ?int $customerId = null, ?array $compatibleTypes = null, ?int $preferredType = null): Schema
    {
        $identification = $schema->getLivewire() instanceof ListAssets
            ? Group::make()
            : Section::make('Identificação')->icon('heroicon-o-cube')->compact();

        $editing = $schema->getRecord() instanceof Asset;
        $identified = Progressive::after('asset_type_id');
        $codeAndStatus = [
            TextEntry::make('internal_code')->tap($identified)->label('Código do equipamento no SEND')->hidden($customerId !== null)->state(fn (?Asset $record) => $record?->internal_code ?? 'Gerado ao salvar'),
            Select::make('status')->tap($identified)->label('Situação')->hidden($customerId !== null)->options(AssetStatus::class)->default(AssetStatus::Active->value)->required()->disabledOn('edit')->helperText(fn (?Asset $record) => $record ? 'Altere a situação nas ações do equipamento.' : null),
        ];

        return $schema->components([
            $identification->schema([
                ...($editing ? $codeAndStatus : []),
                Select::make('customer_id')->label('Cliente')->required()->searchable()->live()->default($customerId)->disabled(fn (?Asset $record) => $customerId !== null || $record !== null)->dehydrated()
                    ->options(fn (?Asset $record) => Customer::query()->when($customerId, fn (Builder $query) => $query->whereKey($customerId))->where(fn (Builder $query) => $query->where('active', true)->when($record, fn (Builder $query) => $query->orWhereKey($record->customer_id)))->orderBy('legal_name')->pluck('legal_name', 'id'))
                    ->afterStateUpdated(function (Set $set): void {
                        $set('customer_location_id', null);
                        $set('sector_catalog_id', null);
                        $set('confirm_duplicates', false);
                    }),
                Select::make('asset_type_id')->tap(Progressive::after('customer_id'))->label('Tipo de equipamento')->required()->searchable()->live()
                    ->default(isset($compatibleTypes[$preferredType]) ? $preferredType : (count($compatibleTypes ?? []) === 1 ? array_key_first($compatibleTypes) : null))
                    ->options(fn (?Asset $record) => $compatibleTypes ?? AssetType::query()->where(fn (Builder $query) => $query->where('active', true)->when($record, fn (Builder $query) => $query->orWhereKey($record->asset_type_id)))->orderBy('name')->pluck('name', 'id'))
                    ->helperText(fn (?Asset $record) => $record ? 'A troca de tipo substitui os campos técnicos do cadastro após sua confirmação.' : null)
                    ->afterStateUpdated(fn (Set $set) => $set('confirm_type_change', false)),
                Checkbox::make('confirm_type_change')->label('Confirmo a troca do tipo e a substituição dos campos técnicos.')->default(false)
                    ->visible(fn (Get $get, ?Asset $record) => $record && filled($get('asset_type_id')) && (int) $get('asset_type_id') !== $record->asset_type_id)->columnSpanFull(),
                ...($editing ? [] : $codeAndStatus),
                TextInput::make('name')->tap($identified)->label('Nome ou descrição')->maxLength(255)->columnSpanFull(),
                TextInput::make('tag')->tap($identified)->label('TAG do equipamento')->helperText('Identificação usada pelo cliente, como MAN-025.')->maxLength(120)->live(onBlur: true)->afterStateUpdated(fn (Set $set) => $set('confirm_duplicates', false)),
                TextInput::make('serial_number')->tap($identified)->label('Número de série')->helperText('Número gravado pelo fabricante.')->maxLength(120)->live(onBlur: true)->afterStateUpdated(fn (Set $set) => $set('confirm_duplicates', false)),
                Callout::make('Possíveis equipamentos duplicados')->warning()->extraAttributes(['role' => 'alert'])
                    ->description(fn (Get $get, ?Asset $record) => new HtmlString(view('filament.assets.duplicates', ['matches' => self::duplicates($get, $record)])->render()))
                    ->visible(fn (Get $get, ?Asset $record) => self::duplicates($get, $record)->isNotEmpty())->columnSpanFull(),
                Checkbox::make('confirm_duplicates')->label('Verifiquei os possíveis duplicados e quero salvar o equipamento.')->default(false)
                    ->visible(fn (Get $get, ?Asset $record) => self::duplicates($get, $record)->isNotEmpty())->columnSpanFull(),
                OptionalSection::make('Fabricante e modelo', 'heroicon-o-tag', ['manufacturer', 'model'])->tap($identified)->columns(2)->schema([
                    TextInput::make('manufacturer')->label('Fabricante')->maxLength(160),
                    TextInput::make('model')->label('Modelo')->maxLength(160),
                ]),
            ])->columns(2)->columnSpanFull(),
            OptionalSection::make('Localização', 'heroicon-o-map-pin', ['customer_location_id', 'sector_catalog_id', 'location_detail', 'movement_reason'])->tap($identified)->schema([
                ...self::locationFields($customerId),
                Textarea::make('movement_reason')->label('Motivo da movimentação (opcional)')->visible(fn (?Asset $record) => $record !== null)->maxLength(10000),
            ])->columns(2)->columnSpanFull(),
            OptionalSection::make('Observações', 'heroicon-o-pencil-square', ['notes'])->tap($identified)->schema([
                Textarea::make('notes')->label('Observações')->hiddenLabel()->rows(3)->maxLength(10000),
            ])->columnSpanFull(),
        ]);
    }

    public static function locationFields(?int $customerId = null, bool $bulk = false): array
    {
        $sector = Select::make('sector_catalog_id')->label('Setor')->searchable()
            ->disabled(fn (Get $get) => ! $get('customer_location_id'))
            ->options(function (Get $get, ?Asset $record) {
                $location = CustomerLocation::query()->find($get('customer_location_id'));
                if (! $location) {
                    return [];
                }
                $current = $record?->locationSector?->sector_catalog_id;

                return SectorCatalog::query()->where('customer_location_type_id', $location->customer_location_type_id)
                    ->where(fn ($query) => $query->where(fn ($q) => $q->where('active', true)->whereHas('locationType', fn ($t) => $t->where('active', true)))->when($current, fn ($q) => $q->orWhereKey($current)))
                    ->orderBy('name')->get()->mapWithKeys(fn ($item) => [$item->id => $item->name.($item->active ? '' : ' (inativo)')]);
            });
        if (! $bulk && (Gate::allows(PermissionKey::SectorCreate->value) || Gate::allows(PermissionKey::LocationCatalogManage->value))) {
            $sector->createOptionForm([TextInput::make('name')->label('Nome do setor')->required()->maxLength(160)])->createOptionModalHeading('Cadastrar setor')
                ->createOptionAction(fn (Action $action) => $action->slideOver()->unsavedChangesAlert()->closeModalByClickingAway(false))
                ->createOptionUsing(function (array $data, Get $get, Schema $schema) use ($customerId) {
                    Gate::authorize('create', Asset::class);
                    $location = CustomerLocation::query()->where('customer_id', $customerId ?? $get('customer_id'))->where('active', true)->findOrFail($get('customer_location_id'));

                    try {
                        $sector = app(ManageLocationCatalog::class)->saveSector(Filament::auth()->user(), $location->customer_location_type_id, null, $data);
                    } catch (ValidationException $failure) {
                        throw FormErrors::forSchema($failure, $schema);
                    }
                    Notification::make()->success()->title('Setor cadastrado')->send();

                    return $sector->id;
                });
        }

        return [
            Select::make('customer_location_id')->label('Unidade ou instalação do equipamento')->searchable()->live()
                ->afterStateUpdated(fn (Set $set) => $set('sector_catalog_id', null))
                ->options(fn (Get $get, ?Asset $record) => CustomerLocation::query()->where('customer_id', $customerId ?? $get('customer_id'))
                    ->where(fn (Builder $query) => $query->where(fn ($q) => $q->where('active', true)->whereHas('locationType', fn ($t) => $t->where('active', true)))->when($record, fn (Builder $query) => $query->orWhereKey($record->customer_location_id)))
                    ->with('locationType')->orderBy('name')->get()->mapWithKeys(fn (CustomerLocation $location) => [$location->id => $location->name.($location->active && $location->locationType->active ? '' : ' (inativa)')])),
            $sector,
            TextInput::make('location_detail')->label('Local exato do equipamento')->placeholder('Painel 3, ao lado da bomba 2.')->maxLength(255),
        ];
    }

    public static function formSpecifications(array $values): array
    {
        return array_map(fn ($value) => is_bool($value) ? ($value ? '1' : '0') : $value, $values);
    }

    public static function technicalFields(array $fields, string $path = 'specifications'): array
    {
        $components = [];
        foreach ($fields as $field) {
            $name = $path.'.'.$field['key'];
            $component = match (SpecificationType::from($field['type'])) {
                SpecificationType::Date => DatePicker::make($name),
                SpecificationType::Integer => TextInput::make($name)->inputMode('numeric')->suffix($field['unit'] ?? null),
                SpecificationType::Decimal => TextInput::make($name)->inputMode('decimal')->suffix($field['unit'] ?? null),
                SpecificationType::Boolean => Select::make($name)->options(['1' => 'Sim', '0' => 'Não']),
                SpecificationType::Select => Select::make($name)->options(array_combine($field['options'], $field['options'])),
                SpecificationType::Text => TextInput::make($name)->maxLength($field['max_length'] ?? 10000),
            };
            $components[] = $component->label($field['label'])
                ->helperText($path === 'specifications' && $field['required'] ? 'Obrigatório na conferência e aprovação, quando aplicável.' : null);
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
                TextEntry::make('internal_code')->label('Código do equipamento no SEND')->copyable(),
                TextEntry::make('status')->label('Situação')->badge(),
                TextEntry::make('customer.legal_name')->label('Cliente'),
                TextEntry::make('assetType.name')->label('Tipo'),
                TextEntry::make('name')->label('Nome ou descrição')->placeholder('—'),
                TextEntry::make('tag')->label('TAG do equipamento')->placeholder('—'),
                TextEntry::make('serial_number')->label('Número de série')->placeholder('—'),
                TextEntry::make('manufacturer')->label('Fabricante')->placeholder('—'),
                TextEntry::make('model')->label('Modelo')->placeholder('—'),
            ])->columns(3)->columnSpanFull(),
            Section::make('Localização')->schema([
                TextEntry::make('location.name')->label('Unidade ou instalação do equipamento')->placeholder('—')->helperText(fn (Asset $record) => $record->location && (! $record->location->active || ! $record->location->locationType->active) ? 'Vínculo inativo preservado' : null),
                TextEntry::make('locationSector.catalog.name')->label('Setor')->placeholder('—')->helperText(fn (Asset $record) => $record->locationSector && ! $record->locationSector->catalog->active ? 'Setor inativo' : null),
                TextEntry::make('location_detail')->label('Local exato do equipamento')->placeholder('—'),
            ])->columns(2)->columnSpanFull(),
            Section::make('Histórico de movimentações')->collapsible()->collapsed()->schema([
                View::make('filament.assets.location-movements')->viewData(fn (Asset $record) => [
                    'movements' => $record->locationMovements()->with('actor.user')->latest('occurred_at')->get(),
                ]),
            ])->columnSpanFull(),
            Section::make('Especificações técnicas')
                ->description(fn (Asset $record) => 'Versão '.$record->schemaVersion->version_no.' · '.($record->specifications === [] ? 'Nenhuma especificação informada' : 'Especificações registradas'))
                ->collapsible()->collapsed()
                ->headerActions([
                    Action::make('editSpecifications')->label('Editar especificações')->icon('heroicon-o-pencil-square')
                        ->authorize(fn (Asset $record) => Gate::allows('update', $record))
                        ->url(fn (Asset $record) => self::getUrl('specifications', ['record' => $record])),
                ])
                ->schema(fn (Asset $record) => array_map(function (array $field) use ($record) {
                    $value = $record->specifications[$field['key']] ?? null;
                    if (is_bool($value)) {
                        $value = $value ? 'Sim' : 'Não';
                    }

                    return TextEntry::make('specifications.'.$field['key'])->label($field['label'])
                        ->state($value)->suffix(isset($field['unit']) ? ' '.$field['unit'] : null)->placeholder('—');
                }, $record->schemaVersion->schema['fields']))->columns(3)->columnSpanFull(),
            Section::make('Próximas intervenções')->schema([
                View::make('filament.assets.next-interventions')->viewData(fn (Asset $record) => [
                    'interventions' => app(CurrentDueDateQuery::class)->forAsset(Filament::auth()->user(), $record),
                ]),
            ])->columnSpanFull(),
            Section::make('Observações')->schema([
                TextEntry::make('notes')->hiddenLabel()->placeholder('—'),
            ])->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query, HasTable $livewire) => $query->with(['customer', 'assetType', 'location', 'locationSector.catalog'])
            ->when(DueDateFilter::active($livewire->getTableFilterState('interventions') ?? []), fn (Builder $q) => $q->with(['executionItems' => fn ($items) => $items->where(fn ($occurrences) => $occurrences->whereNotNull('performed_on')->orWhereNotNull('started_at'))->with(['currentTechnicalRecord', 'dueRecords.revision.certificate'])])))
            ->columns([
                TextColumn::make('internal_code')->label('Identificação')->weight('semibold')->searchable(['internal_code', 'tag', 'serial_number'])->sortable()
                    ->description(fn (Asset $record) => implode(' · ', array_filter([
                        filled($record->tag) ? 'TAG '.$record->tag : null,
                        filled($record->serial_number) ? 'Série '.$record->serial_number : null,
                    ])))->wrap()->visibleFrom('md'),
                TextColumn::make('name')->label('Equipamento')->state(fn (Asset $record) => filled($record->name) ? $record->name : $record->assetType->name)
                    ->searchable()->sortable()->wrap()
                    ->description(fn (Asset $record) => view('filament.assets.mobile-description', ['record' => $record])),
                TextColumn::make('customer.legal_name')->label('Cliente')->searchable()->sortable()->wrap()->visibleFrom('md'),
                TextColumn::make('assetType.name')->label('Tipo')->sortable()->wrap()->visibleFrom('lg'),
                TextColumn::make('location.name')->label('Localização')->placeholder('—')->sortable()->wrap()->visibleFrom('xl')
                    ->description(fn (Asset $record) => implode(' · ', array_filter([$record->locationSector?->catalog?->name, $record->location_detail]))),
                TextColumn::make('status')->label('Situação')->badge()->sortable(),
                TextColumn::make('current_interventions')->label('Próximas intervenções')->wrap()->listWithLineBreaks()
                    ->visible(fn (HasTable $livewire) => DueDateFilter::active($livewire->getTableFilterState('interventions') ?? []))
                    ->state(function (Asset $record, HasTable $livewire) {
                        $filters = $livewire->getTableFilterState('interventions') ?? [];

                        return app(CurrentDueDateQuery::class)->summarize($record->executionItems)
                            ->filter(fn ($row) => DueDateFilter::matches($filters, $row['service'], $row['date_state'], $row['definition']['next_due_date'] ?? null))
                            ->map(fn ($row) => $row['service'].' · '.(filled($row['definition']['next_due_date'] ?? null) ? Carbon::parse($row['definition']['next_due_date'])->format('d/m/Y').' · ' : '').DueDateFilter::STATES[$row['date_state']].($row['confirmed'] ? '' : ' (sem confirmação)'))->all();
                    }),
            ])
            ->searchPlaceholder('TAG, série, código')->searchDebounce('400ms')
            ->filters([
                SelectFilter::make('customer_id')->label('Cliente')->options(fn () => Customer::query()->orderBy('legal_name')->pluck('legal_name', 'id'))->searchable(),
                SelectFilter::make('asset_type_id')->label('Tipo')->options(fn () => AssetType::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
                SelectFilter::make('customer_location_id')->label('Localização')->options(fn () => CustomerLocation::query()->with('customer')->orderBy('name')->get()->mapWithKeys(fn (CustomerLocation $location) => [$location->id => $location->name.' · '.$location->customer->legal_name]))->searchable(),
                SelectFilter::make('sector_catalog')->label('Setor')->options(fn () => SectorCatalog::query()->with('locationType')->orderBy('name')->get()->mapWithKeys(fn ($item) => [$item->id => $item->name.' · '.$item->locationType->name]))
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->whereHas('locationSector', fn ($q) => $q->where('sector_catalog_id', $data['value'])) : $query)->searchable(),
                SelectFilter::make('status')->label('Situação')->options(AssetStatus::class),
                Filter::make('interventions')->label('Próximas intervenções')->schema([
                    TextInput::make('service')->label('Serviço')->maxLength(160),
                    Select::make('due_state')->label('Situação do prazo')->options(DueDateFilter::STATES),
                    DatePicker::make('due_from')->label('A partir de'),
                    DatePicker::make('due_to')->label('Até'),
                ])->query(fn (Builder $query, array $data) => DueDateFilter::active($data)
                    ? $query->whereIntegerInRaw('assets.id', app(CurrentDueDateQuery::class)->matchingAssets(Filament::auth()->user(), Asset::query(), $data)) : $query)
                    ->indicateUsing(fn (array $data) => DueDateFilter::active($data) ? 'Próximas intervenções' : null),
            ])->defaultSort('internal_code', 'desc')->paginated([10, 25, 50])->defaultPaginationPageOption(25)
            ->enforcePaginationPageOptions()->loadingSkeleton()
            ->emptyStateHeading('Nenhum equipamento encontrado')
            ->emptyStateDescription('Cadastre um equipamento ou altere os filtros da busca.')
            ->recordUrl(fn (Asset $record) => self::getUrl('view', ['record' => $record]))
            ->toolbarActions([
                BulkAction::make('move')->label('Movimentar equipamentos')->icon('heroicon-o-arrows-right-left')
                    ->authorize(fn () => Gate::allows('viewAny', Asset::class))->slideOver()->unsavedChangesAlert()->closeModalByClickingAway(false)
                    ->schema(function (BulkAction $action) {
                        $records = $action->getSelectedRecords();
                        $customer = $records->pluck('customer_id')->unique();
                        if ($customer->count() !== 1) {
                            return [TextEntry::make('notice')->state('Selecione equipamentos de um único cliente.')];
                        }

                        return [...self::locationFields($customer->first(), true), Textarea::make('movement_reason')->label('Motivo (opcional)')->maxLength(10000)];
                    })
                    ->action(function (BulkAction $action, $records, array $data, SaveAsset $save): void {
                        if ($records->pluck('customer_id')->unique()->count() !== 1) {
                            Notification::make()->danger()->persistent()->title('Selecione equipamentos de um único cliente')->send();
                            $action->halt();
                        }
                        try {
                            $save->move(Filament::auth()->user(), $records->modelKeys(), $data);
                        } catch (ValidationException $failure) {
                            throw FormErrors::forSchema($failure, $action->getLivewire()->getSchema($action->getLivewire()->getMountedActionSchemaName()));
                        }
                        Notification::make()->success()->title('Equipamentos movimentados')->send();
                    })->deselectRecordsAfterCompletion(),
            ])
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
            'specifications' => EditAssetSpecifications::route('/{record}/specifications'),
        ];
    }
}
