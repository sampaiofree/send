<?php

namespace App\Filament\Resources;

use App\Actions\CustomerRequests\RequestRegistration;
use App\Enums\CustomerRequestStatus;
use App\Filament\Resources\CustomerRequestResource\EquipmentOptions;
use App\Filament\Resources\CustomerRequestResource\Pages;
use App\Filament\Support\CaseItemsSection;
use App\Filament\Support\CaseNavigation;
use App\Filament\Support\CatalogFields;
use App\Filament\Support\EditableItems;
use App\Filament\Support\ItemModes;
use App\Filament\Support\OptionalSection;
use App\Filament\Support\Progressive;
use App\Filament\Support\RegistrationActions;
use App\Models\AssetTypeVersion;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\ServiceCase;
use App\Models\TenantMembership;
use App\Services\PlannedMode;
use App\Services\Proposals\ProposalTotals;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class CustomerRequestResource extends Resource
{
    public const INTERNAL_NOTES_LABEL = 'Observações internas do atendimento';

    public const INTERNAL_NOTES_HELP = 'Este texto é de uso interno e não aparece na proposta do cliente.';

    protected static ?string $model = CustomerRequest::class;

    protected static ?string $modelLabel = 'solicitação';

    protected static ?string $pluralModelLabel = 'Solicitações';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox';

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return ! ServiceCase::enabled() && $record->status === CustomerRequestStatus::AwaitingProposal
            ? Gate::inspect('convert', $record)
            : parent::getEditAuthorizationResponse($record);
    }

    public static function canEditCaseDetails(ServiceCase $case, CustomerRequest $request): bool
    {
        return $case->allowsChanges() && ! $case->proposal_id && ! $case->work_order_id
            && $case->customer_request_id === $request->id && Gate::allows('update', $request);
    }

    public static function loadDetails(CustomerRequest $request): CustomerRequest
    {
        return $request->loadMissing(['customer', 'attendant.user', 'contact', 'location', 'items.service', 'items.location',
            'items.assetType', 'items.asset:id,internal_code,tag,name,serial_number', 'items.schemaVersion', 'files']);
    }

    public static function form(Schema $schema): Schema
    {
        $record = $schema->getRecord();
        $options = new RegistrationActions(new RequestRegistration($record));
        $select = fn (Select $component, $livewire, $old, $state) => $livewire->selectEquipment($component, $old, $state);
        $pricing = $record?->status === CustomerRequestStatus::AwaitingProposal && ! ServiceCase::enabled();
        $newCase = $record === null && ServiceCase::navigation();
        $detailsOnly = $schema->getLivewire()->caseDetailsOnly ?? false;
        $services = $newCase || $detailsOnly ? collect() : $options->services();
        $sections = self::requestSections($record, $options, $select, $pricing, $newCase, $services, $detailsOnly);
        if ($newCase || $detailsOnly) {
            return $schema->components($sections);
        }

        $equipment = new EquipmentOptions($record);
        $fields = fn (Get $get, $livewire) => $equipment->fields($livewire, $get('asset_type_version_id'));
        $commercial = Gate::allows('create', Proposal::class);
        $caseItems = $schema->getLivewire()->caseItemsOnly ?? false;
        $generate = ! $caseItems && $commercial && Gate::allows('generateProposal', CustomerRequest::class);
        $registerAsset = $options->asset('../../customer_id', null, 'asset_type_id')->hidden($pricing);
        $registerService = $options->service(fn (Get $get, $livewire) => $get('asset_id')
            ? ($livewire->equipmentVersions[$get('asset_type_version_id')] ?? null)
            : $get('asset_type_id'));
        $instructions = $caseItems
            ? Group::make()
            : OptionalSection::make('Instruções do serviço', 'heroicon-o-adjustments-horizontal', ['measurement_range', 'calibration_points'])
                ->tap(Progressive::after(['description', 'service_id']))->columns(2);
        $needsProposalType = fn (Get $get) => $generate && $pricing && ! $get('asset_id') && ! $get('asset_type_id') && $services->get($get('service_id'))?->requires_asset;
        $suggestion = fn (Get $get) => $options->suggestedPrice($get, $record);

        return $schema->components([
            ...$sections,
            CaseItemsSection::make()->tap(Progressive::after('customer_id'))->compact()->columnSpanFull()->schema([
                EditableItems::make('items')->label('Itens solicitados')->maxItems(100)->addable(! $pricing)->deletable(! $pricing)
                    ->itemTable('request', $services, [
                        Hidden::make('id'),
                        Hidden::make('asset_type_version_id'),
                        Textarea::make('description')->columnSpanFull()->disabled($pricing)->label('O que o cliente pediu?')->placeholder('Descreva o pedido')->required(fn (Get $get) => blank($get('service_id')))->rows(1)->autosize()->maxLength(10000),
                        Select::make('asset_id')->label('Equipamento do cliente')->searchable()->live()->placeholder('Equipamento')
                            ->disabled(fn (Get $get) => $pricing || ! $get('../../customer_id'))
                            ->searchPrompt('Busque pelo código, nome, TAG ou número de série')
                            ->getSearchResultsUsing(fn (Get $get, string $search) => $equipment->search($get('../../customer_id'), $search))
                            ->getOptionLabelUsing(fn ($livewire, $value) => $equipment->selected($livewire, $value))
                            ->belowContent($registerAsset->label('Cadastrar equipamento do cliente'))
                            ->afterStateUpdated($select),
                        Select::make('asset_type_id')->tap(CatalogFields::searchable(...))->hidden($needsProposalType)->label('Tipo de equipamento')->options(fn () => $options->compatibleTypes(null))->live()
                            ->when(! $pricing, fn (Select $field) => $field->belowContent(
                                $options->assetType($record?->customer_id)->visible(fn (Get $get) => blank($get('asset_id')))
                            ))
                            ->placeholder(fn (Get $get, $livewire) => $options->compatibleTypes(null)->get($livewire->equipmentVersions[$get('asset_type_version_id')] ?? null) ?? 'Tipo de equipamento')
                            ->disabled(fn (Get $get) => $pricing || filled($get('asset_id')))->afterStateUpdated($select),
                        ...($generate && $pricing ? [
                            Select::make('proposal_asset_type_id')->tap(CatalogFields::searchable(...))->label('Tipo de equipamento na proposta')
                                ->visible($needsProposalType)
                                ->options(fn () => $options->compatibleTypes(null))->helperText('Usado apenas ao gerar a proposta agora.'),
                        ] : []),
                        self::equipmentSection($fields, $pricing),
                        TextInput::make('quantity')->label('Quantidade')->required()->default('1')->inputMode('decimal')->live(debounce: 350, condition: $commercial)
                            ->formatStateUsing(fn ($state) => str_contains((string) $state, '.') ? rtrim(rtrim($state, '0'), '.') : $state)
                            ->disabled(fn (Get $get) => $pricing || filled($get('asset_id')))->dehydrated()->dehydrateStateUsing(fn ($state) => str_replace(',', '.', (string) $state)),
                        Select::make('service_id')->tap(CatalogFields::searchable(...))->label('Serviço')->placeholder('Serviço')
                            ->options(function (Get $get, $livewire) use ($services) {
                                $typeId = $get('asset_id') ? ($livewire->equipmentVersions[$get('asset_type_version_id')] ?? null) : $get('asset_type_id');

                                return ($typeId ? $services->filter(fn ($service) => $service->acceptsAssetType((int) $typeId)) : $services)->pluck('name', 'id');
                            })->live()
                            ->belowContent([$options->plannedClassification(request: true), $registerService])
                            ->afterStateUpdated(function (Get $get, Set $set, $old, $state) use ($commercial, $generate, $services) {
                                if ((string) $old !== (string) $state) {
                                    $set('planned_mode', null);
                                    if (PlannedMode::resolve($services->get($state)?->execution_modes, $get('../../default_mode'), null) !== 'field') {
                                        $set('customer_location_id', null);
                                    }
                                }
                                if ($commercial && (string) $old !== (string) $state) {
                                    $set('negotiated_price', null);
                                    if ($generate) {
                                        $set('proposal_asset_type_id', null);
                                    }
                                }
                            }),
                        ...ItemModes::fields($services, 'request'),
                        ItemModes::location($options, $pricing, $record?->items->pluck('customer_location_id', 'id')->all() ?? [])
                            ->visible(fn (Get $get) => PlannedMode::resolve($services->get($get('service_id'))?->execution_modes, $get('../../default_mode'), $get('planned_mode')) === 'field'),
                        ...($commercial ? self::itemPrices($suggestion, $caseItems) : []),
                        Textarea::make('notes')->label('Observação')->disabled($pricing)->maxLength(5000)->autosize()
                            ->helperText('Este texto vai para as instruções técnicas da proposta e pode ser visto pelo cliente.')
                            ->rows($caseItems ? 2 : 1)->columnSpan(['default' => $caseItems ? 'full' : 1]),
                        $instructions->disabled($pricing)->columnSpanFull()->schema([
                            TextInput::make('measurement_range')->label('Faixa informada na solicitação original')->maxLength(255)
                                ->visible(fn (Get $get, $livewire) => in_array((int) $get('id'), $livewire->legacyRanges, true)),
                            Textarea::make('calibration_points')->label('Pontos de calibração')->placeholder('Inclua a faixa solicitada, se houver.')->maxLength(2000)->rows(2)->columnSpanFull(),
                        ]),
                    ], ['quantity' => 'Qtd.', ...($commercial ? ['negotiated_price' => 'Valor negociado', 'line_total' => 'Valor total'] : [])], $caseItems ? $options : null),
            ]),
        ]);
    }

    private static function equipmentSection(Closure $fields, bool $pricing): Section
    {
        return Section::make('Dados do equipamento')->icon('heroicon-o-clipboard-document-list')->compact()
            ->disabled($pricing)->columnSpanFull()->columns(2)
            ->visible(fn (Get $get, $livewire) => filled($fields($get, $livewire)))
            ->description('Dados opcionais deste pedido. O cadastro do equipamento será mantido.')
            ->schema(function (Section $component, Get $get, $livewire) use ($fields) {
                $key = str($component->getStatePath())->after('data.items.')->before('.')->toString();
                $suggestions = $livewire->suggestedItems[$key] ?? [];
                $definitions = $fields($get, $livewire);
                $basic = $technical = [];
                foreach (AssetResource::technicalFields($definitions, 'equipment_data', $suggestions) as $index => $input) {
                    $field = $definitions[$index]['key'];
                    if (isset(AssetTypeVersion::REQUEST_ATTRIBUTES[$field])) {
                        $basic[] = $input;
                    } else {
                        $technical[] = $input;
                    }
                }
                if ($technical) {
                    $basic[] = Fieldset::make('Especificações técnicas')->contained(false)->columnSpanFull()->schema($technical);
                }

                return $basic;
            });
    }

    private static function itemPrices(Closure $suggestion, bool $caseItems): array
    {
        $suggested = TextEntry::make('suggested_price')->label('Preço sugerido')
            ->state(fn (Get $get) => ($price = $suggestion($get)) !== null ? ProposalTotals::format($price) : '—');
        $negotiated = TextInput::make('negotiated_price')->label('Valor negociado')->inputMode('decimal')->live(debounce: 350)
            ->placeholder('—')->disabled(fn (Get $get) => blank($get('service_id')))
            ->formatStateUsing(fn ($state) => filled($state) ? str_replace('.', ',', (string) $state) : null)
            ->dehydrateStateUsing(fn ($state) => filled($state) ? str_replace(',', '.', (string) $state) : null);
        $total = TextEntry::make('line_total')->label('Valor total')->weight('semibold')
            ->state(function (Get $get) use ($suggestion) {
                $unit = filled($get('negotiated_price')) ? $get('negotiated_price') : $suggestion($get);
                $line = ProposalTotals::previewLine(['quantity' => $get('quantity'), 'unit_price' => $unit]);

                return $line ? ProposalTotals::format($line['line_total']) : '—';
            });

        return $caseItems
            ? [$negotiated, Group::make([$suggested, $total])->columns(['default' => 2])->columnSpanFull()]
            : [$suggested, $negotiated, $total];
    }

    private static function requestSections(?CustomerRequest $record, RegistrationActions $options, Closure $select, bool $pricing, bool $newCase, Collection $services, bool $detailsOnly): array
    {
        $context = app(TenantContext::class);
        $registeredBy = 'Registrado por '.($record?->attendant->user->name ?? $context->actor()->name).' · '
            .($record?->created_at ?? now())->timezone($context->tenant()->timezone)->format('d/m/Y');
        $customer = Select::make('customer_id')->label('Cliente')->options(fn () => $options->customers())->searchable()->required()->live()
            ->disabled($record !== null)->dehydrated()->belowContent($options->customer()->visible(! $record))
            ->afterStateUpdated($select);
        $contact = Select::make('customer_contact_id')->label('Solicitante')->searchable()->disabled(fn (Get $get) => ! $get('customer_id'))
            ->options(fn (Get $get) => $options->contacts($get('customer_id')))->belowContent($options->contact()->hidden($pricing));
        $location = Select::make('customer_location_id')->label('Unidade ou instalação')->searchable()->live()->disabled(fn (Get $get) => ! $get('customer_id'))
            ->options(fn (Get $get) => $options->locations($get('customer_id')))->belowContent($options->location()->hidden($pricing));
        $mode = ItemModes::header($services, 'request', openingRequest: $record === null);
        $notes = Textarea::make('notes')->label(self::INTERNAL_NOTES_LABEL)->helperText(self::INTERNAL_NOTES_HELP)
            ->rows(2)->maxLength(10000)->columnSpanFull();
        $inCase = ServiceCase::navigation();
        if ($inCase && ! $pricing) {
            $contact->required(fn ($livewire) => empty($livewire->caseItemsOnly))
                ->placeholder(fn (Get $get) => ($id = $record?->customer_id ?? $get('customer_id')) && $options->contacts($id)->isEmpty()
                    ? 'Nenhum contato ativo' : 'Selecione o solicitante')
                ->validationMessages(['required' => $newCase ? 'Selecione um solicitante para abrir o atendimento.' : 'Selecione um solicitante para salvar o atendimento.']);
        }
        if ($detailsOnly) {
            return [
                $customer->options([$record->customer_id => $record->customer->legal_name]),
                $contact->options(fn () => $options->contacts($record->customer_id)),
                $location->options(fn () => $options->locations($record->customer_id)),
                $mode,
                $notes,
            ];
        }
        $customerSelected = Progressive::after('customer_id');

        if ($newCase) {
            return [
                Section::make('Dados do cliente')->icon('heroicon-o-user-circle')->compact()->columns(['lg' => 3])->columnSpanFull()
                    ->schema([$customer, $contact->tap($customerSelected), $location->tap($customerSelected)]),
                Section::make('Informações do atendimento')->icon('heroicon-o-calendar-days')->compact()->description($registeredBy)
                    ->tap($customerSelected)->columnSpanFull()->schema([$mode, $notes]),
            ];
        }

        return [
            Section::make('Atendimento')->disabled($pricing)->icon('heroicon-o-user-circle')->compact()->description($registeredBy)
                ->columns(2)->columnSpanFull()->schema([
                    $customer,
                    $mode,
                    OptionalSection::make($inCase ? 'Contato, local e observações' : 'Contato, local, prazo e observações', 'heroicon-o-calendar-days',
                        ['customer_contact_id', 'customer_location_id', 'desired_date', 'notes'])
                        ->tap(CaseNavigation::editTarget('case-contact'))->tap($customerSelected)->columns(2)
                        ->schema([
                            $contact,
                            $location,
                            ...($inCase ? [] : [DatePicker::make('desired_date')->label('Data desejada pelo cliente')]),
                            $notes,
                        ]),
                ]),
        ];
    }

    public static function visibleStatuses(): Collection
    {
        if (ServiceCase::enabled()) {
            return collect(CustomerRequestStatus::CASE_STATUSES);
        }

        return collect(CustomerRequestStatus::cases())->reject(fn ($status) => $status === CustomerRequestStatus::Completed)
            ->reject(fn (CustomerRequestStatus $status) => $status === CustomerRequestStatus::Linked && ! CustomerRequest::query()->where('status', $status)->exists());
    }

    public static function table(Table $table): Table
    {
        $zone = app(TenantContext::class)->tenant()->timezone;

        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'attendant.user'])->withCount('items'))
            ->columns([
                TextColumn::make('customer.legal_name')->label('Cliente')->searchable()->wrap()->weight('semibold')
                    ->description(fn (CustomerRequest $record) => '#'.$record->id.' · '.$record->created_at->timezone($zone)->format('d/m/Y')),
                TextColumn::make('desired_date')->label('Data desejada')->date('d/m/Y')->placeholder('—')->sortable()->visibleFrom('md'),
                TextColumn::make('attendant.user.name')->color('gray')->label('Registrado por')->visibleFrom('lg'),
                TextColumn::make('items_count')->color('gray')->label('Itens')->alignCenter()->visibleFrom('md'),
                TextColumn::make('status')->label('Situação')->badge()->wrap()
                    ->state(fn (CustomerRequest $record) => ServiceCase::enabled() ? $record->status->forCase() : $record->status),
            ])->filters([
                SelectFilter::make('status')->label('Situação')->options(fn () => self::visibleStatuses()
                    ->mapWithKeys(fn (CustomerRequestStatus $status) => [$status->value => $status->getLabel()])->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $value) => $q->whereIn('status', ServiceCase::enabled() ? CustomerRequestStatus::caseValues($value) : [$value]))),
                SelectFilter::make('customer_id')->label('Cliente')->searchable()->options(fn () => Customer::query()->orderBy('legal_name')->pluck('legal_name', 'id')),
                SelectFilter::make('created_by_membership_id')->label('Registrado por')->searchable()->options(fn () => TenantMembership::query()->where('tenant_id', app(TenantContext::class)->tenantId())->whereIn('id', CustomerRequest::query()->select('created_by_membership_id'))->with('user')->get()->pluck('user.name', 'id')),
                Filter::make('period')->schema([DatePicker::make('from')->label('Registrada a partir de'), DatePicker::make('until')->label('Registrada até')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $date) => $q->where('created_at', '>=', CarbonImmutable::parse($date, $zone)->startOfDay()->utc()))
                        ->when($data['until'] ?? null, fn ($q, $date) => $q->where('created_at', '<', CarbonImmutable::parse($date, $zone)->addDay()->startOfDay()->utc())))
                    ->indicateUsing(fn (array $data) => array_filter(['from' => filled($data['from'] ?? null) ? 'De '.CarbonImmutable::parse($data['from'])->format('d/m/Y') : null, 'until' => filled($data['until'] ?? null) ? 'Até '.CarbonImmutable::parse($data['until'])->format('d/m/Y') : null])),
            ])->searchPlaceholder('Buscar por cliente')->defaultSort('id', 'desc')->paginated([10, 25, 50])->enforcePaginationPageOptions()->loadingSkeleton()
            ->recordUrl(fn (CustomerRequest $record) => self::getUrl('view', ['record' => $record]))
            ->recordActions([ActionGroup::make([
                ViewAction::make()->label('Abrir solicitação'),
                EditAction::make()->label(fn (CustomerRequest $record) => $record->status === CustomerRequestStatus::AwaitingProposal ? 'Editar serviços e valores' : 'Editar rascunho'),
                Action::make('convert')->label('Gerar proposta')->icon('heroicon-o-document-plus')
                    ->visible(fn () => ! ServiceCase::navigation())->authorize('convert')
                    ->url(fn (CustomerRequest $record) => ProposalResource::getUrl('create', ['source_request' => $record->id])),
            ])])
            ->emptyStateHeading('Nenhuma solicitação encontrada')->emptyStateDescription('Confira os filtros ou registre uma nova solicitação.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListCustomerRequests::route('/'), 'create' => Pages\CreateCustomerRequest::route('/create'), 'view' => Pages\ViewCustomerRequest::route('/{record}'), 'edit' => Pages\EditCustomerRequest::route('/{record}/edit')];
    }
}
