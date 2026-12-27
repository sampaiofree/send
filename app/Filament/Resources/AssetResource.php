<?php

namespace App\Filament\Resources;

use App\Actions\Assets\SaveAsset;
use App\Actions\Registrations\CatalogRegistration;
use App\Actions\Registrations\RegistrationContext;
use App\Enums\AssetStatus;
use App\Enums\SpecificationType;
use App\Filament\Resources\AssetResource\Pages\EditAsset;
use App\Filament\Resources\AssetResource\Pages\EditAssetSpecifications;
use App\Filament\Resources\AssetResource\Pages\ListAssets;
use App\Filament\Resources\AssetResource\Pages\ViewAsset;
use App\Filament\Support\CatalogFields;
use App\Filament\Support\FormErrors;
use App\Filament\Support\OptionalSection;
use App\Filament\Support\Progressive;
use App\Filament\Support\RegistrationActions;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\CustomerLocation;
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
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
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
use Illuminate\Support\Facades\Gate;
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

    public static function basicForm(Schema $schema, ?int $customerId = null, ?int $serviceId = null, ?int $preferredType = null, ?RegistrationContext $origin = null): Schema
    {
        $editing = $schema->getRecord() instanceof Asset;
        $registrations = new RegistrationActions(new CatalogRegistration(
            Asset::class, $editing ? $schema->getRecord()->id : null, $origin, $customerId, $serviceId,
        ));
        $identified = Progressive::after('asset_type_id');
        $codeAndStatus = [
            TextEntry::make('internal_code')->tap($identified)->label('Código do equipamento no SEND')->hidden($customerId !== null)->state(fn (?Asset $record) => $record?->internal_code ?? 'Gerado ao salvar'),
            Select::make('status')->tap($identified)->label('Situação')->hidden($customerId !== null)->options(AssetStatus::class)->default(AssetStatus::Active->value)->required()->disabledOn('edit')->helperText(fn (?Asset $record) => $record ? 'Altere a situação nas ações do equipamento.' : null),
        ];

        return $schema->components([
            Section::make('Identificação')->icon('heroicon-o-cube')->compact()->schema([
                ...($editing ? $codeAndStatus : []),
                Select::make('customer_id')->label('Cliente')->required()->searchable()->live()->default($customerId)->disabled(fn (?Asset $record) => $customerId !== null || $record !== null)->dehydrated()
                    ->options(fn (?Asset $record) => Customer::query()->when($customerId, fn (Builder $query) => $query->whereKey($customerId))->where(fn (Builder $query) => $query->where('active', true)->when($record, fn (Builder $query) => $query->orWhereKey($record->customer_id)))->orderBy('legal_name')->pluck('legal_name', 'id'))
                    ->afterStateUpdated(function (Set $set): void {
                        $set('customer_location_id', null);
                        $set('location_detail', null);
                        $set('confirm_duplicates', false);
                    }),
                Select::make('asset_type_id')->tap(CatalogFields::searchable(...))->tap(Progressive::after('customer_id'))->label('Tipo de equipamento')->required()->live()
                    ->belowContent([
                        $registrations->assetType($customerId, $serviceId),
                        Text::make('A troca de tipo substitui os campos técnicos do cadastro após sua confirmação.')->visible($editing),
                    ])
                    ->default(function () use ($origin, $registrations, $serviceId, $preferredType) {
                        if (! $origin) {
                            return null;
                        }
                        $types = $registrations->compatibleTypes($serviceId);

                        return $types->has($preferredType) ? $preferredType : ($types->count() === 1 ? $types->keys()->first() : null);
                    })
                    ->options(fn (?Asset $record) => $origin ? $registrations->compatibleTypes($serviceId) : AssetType::query()->where(fn (Builder $query) => $query->where('active', true)->when($record, fn (Builder $query) => $query->orWhereKey($record->asset_type_id)))->orderBy('name')->pluck('name', 'id'))
                    ->afterStateUpdated(fn (Set $set) => $set('confirm_type_change', false)),
                Checkbox::make('confirm_type_change')->label('Confirmo a troca do tipo e a substituição dos campos técnicos.')->default(false)
                    ->visible(fn (Get $get, ?Asset $record) => $record && filled($get('asset_type_id')) && (int) $get('asset_type_id') !== $record->asset_type_id)->columnSpanFull(),
                ...($editing ? [] : $codeAndStatus),
                TextInput::make('name')->tap(CatalogFields::watch(...))->tap($identified)->label('Nome ou descrição')->maxLength(255)->columnSpanFull(),
                TextInput::make('tag')->tap(CatalogFields::watch(...))->tap($identified)->label('TAG do equipamento')->helperText('Identificação usada pelo cliente, como MAN-025.')->maxLength(120),
                TextInput::make('serial_number')->tap(CatalogFields::watch(...))->tap($identified)->label('Número de série')->helperText('Número gravado pelo fabricante.')->maxLength(120),
                ...CatalogFields::review(Asset::class, $origin !== null, $customerId, $serviceId),
                OptionalSection::make('Fabricante e modelo', 'heroicon-o-tag', ['manufacturer', 'model'])->tap($identified)->columns(2)->schema([
                    TextInput::make('manufacturer')->tap(CatalogFields::watch(...))->label('Fabricante')->maxLength(160),
                    TextInput::make('model')->tap(CatalogFields::watch(...))->label('Modelo')->maxLength(160),
                ]),
            ])->columns(2)->columnSpanFull(),
            OptionalSection::make('Localização', 'heroicon-o-map-pin', ['customer_location_id', 'location_detail', 'movement_reason'])->tap($identified)->schema([
                ...self::locationFields($customerId, registrations: $registrations),
                Textarea::make('movement_reason')->label('Motivo da movimentação (opcional)')->visible(fn (?Asset $record) => $record !== null)->maxLength(10000),
            ])->columns(2)->columnSpanFull(),
            OptionalSection::make('Observações', 'heroicon-o-pencil-square', ['notes'])->tap($identified)->schema([
                Textarea::make('notes')->label('Observações')->hiddenLabel()->rows(3)->maxLength(10000),
            ])->columnSpanFull(),
        ]);
    }

    public static function locationFields(?int $customerId = null, ?RegistrationActions $registrations = null): array
    {
        return [
            Select::make('customer_location_id')->label('Unidade ou instalação do equipamento')->searchable()
                ->when($registrations, fn (Select $field) => $field->belowContent($registrations->location($customerId ?? 'customer_id')))
                ->options(fn (Get $get, ?Asset $record) => $registrations
                    ? $registrations->locations($customerId ?? $get('customer_id'), $record?->customer_location_id)
                    : CustomerLocation::query()->where('customer_id', $customerId)->where('active', true)->orderBy('name')->pluck('name', 'id')),
            TextInput::make('location_detail')->label('Complemento da localização')->maxLength(512)
                ->placeholder('Ex.: Sala de máquinas, painel 03'),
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
                TextEntry::make('location.name')->label('Unidade ou instalação do equipamento')->placeholder('—')->helperText(fn (Asset $record) => $record->location && ! $record->location->active ? 'Vínculo inativo preservado' : null),
                TextEntry::make('location_detail')->label('Complemento da localização')->placeholder('—'),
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
        return $table->modifyQueryUsing(fn (Builder $query, HasTable $livewire) => $query->with(['customer', 'assetType', 'location'])
            ->when(DueDateFilter::active($livewire->getTableFilterState('interventions') ?? []), fn (Builder $q) => $q->with(['executionItems' => fn ($items) => $items->where(fn ($occurrences) => $occurrences->whereNotNull('performed_on')->orWhereNotNull('started_at'))->with(['currentTechnicalRecord', 'dueRecords.revision.certificate'])])))
            ->columns([
                TextColumn::make('internal_code')->label('Identificação')->weight('semibold')->searchable(['internal_code', 'tag', 'serial_number'])->sortable()
                    ->description(fn (Asset $record) => implode(' · ', array_filter([
                        filled($record->tag) ? 'TAG '.$record->tag : null,
                        filled($record->serial_number) ? 'Série '.$record->serial_number : null,
                    ])))->wrap()->visibleFrom('md'),
                TextColumn::make('name')->label('Equipamento')->state(fn (Asset $record) => filled($record->name) ? $record->name : $record->assetType->name)
                    ->searchable(['name', 'location_detail'])->sortable()->wrap()
                    ->description(fn (Asset $record) => view('filament.assets.mobile-description', ['record' => $record])),
                TextColumn::make('customer.legal_name')->label('Cliente')->searchable()->sortable()->wrap()->visibleFrom('md'),
                TextColumn::make('assetType.name')->label('Tipo')->sortable()->wrap()->visibleFrom('lg'),
                TextColumn::make('location.name')->label('Localização')->placeholder('—')->searchable()->sortable()->wrap()->visibleFrom('xl')
                    ->description(fn (Asset $record) => $record->location_detail),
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
            ->searchPlaceholder('TAG, série, código ou localização')->searchDebounce('400ms')
            ->filters([
                SelectFilter::make('customer_id')->label('Cliente')->options(fn () => Customer::query()->orderBy('legal_name')->pluck('legal_name', 'id'))->searchable(),
                SelectFilter::make('asset_type_id')->label('Tipo')->options(fn () => AssetType::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
                SelectFilter::make('customer_location_id')->label('Localização')->options(fn () => CustomerLocation::query()->with('customer')->orderBy('name')->get()->mapWithKeys(fn (CustomerLocation $location) => [$location->id => $location->name.' · '.$location->customer->legal_name]))->searchable(),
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
            ->emptyStateDescription('Confira os filtros da busca. O cadastro de novos equipamentos é feito no atendimento ou na importação de certificados.')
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

                        return [...self::locationFields($customer->first()), Textarea::make('movement_reason')->label('Motivo (opcional)')->maxLength(10000)];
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
            'view' => ViewAsset::route('/{record}'),
            'edit' => EditAsset::route('/{record}/edit'),
            'specifications' => EditAssetSpecifications::route('/{record}/specifications'),
        ];
    }
}
