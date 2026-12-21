<?php

namespace App\Filament\Resources;

use App\Actions\WorkOrders\WorkOrderRegistration;
use App\Enums\PermissionKey;
use App\Enums\ServiceExecutionMode;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\WorkOrderResource\Pages;
use App\Filament\Support\OptionalSection;
use App\Filament\Support\Progressive;
use App\Filament\Support\RegistrationActions;
use App\Models\Customer;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use App\Services\Locations\ExecutionLocation;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class WorkOrderResource extends Resource
{
    protected static ?string $model = WorkOrder::class;

    protected static ?string $modelLabel = 'ordem de serviço';

    protected static ?string $navigationLabel = 'Ordens de serviço';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Ordens de serviço';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    private static function coordinators(bool $restrict = false, ?int $current = null): array
    {
        $context = app(TenantContext::class);

        return TenantMembership::query()->where('tenant_id', $context->tenantId())->where('status', 'active')->whereNull('disabled_at')
            ->whereHas('user', fn ($q) => $q->whereNull('disabled_at'))->with('user')->orderBy('id')
            ->when($restrict, fn ($q) => $q->whereKey(array_filter([$current, $context->membership()->id])))
            ->get()->mapWithKeys(fn ($m) => [$m->id => $m->user->name])->sort()->all();
    }

    public static function form(Schema $schema): Schema
    {
        return self::planningForm($schema);
    }

    public static function planningForm(Schema $schema, bool $revision = false, array $prefix = []): Schema
    {
        $registrations = new RegistrationActions(new WorkOrderRegistration($schema->getRecord(), $revision));

        $record = $schema->getRecord();
        $commercialDraft = $record?->source_proposal_id ? $record->draftRevision : null;

        $customerSelected = Progressive::after('customer_id');

        return $schema->components([
            ...$prefix,
            Section::make($revision ? 'Dados da revisão' : 'Dados do atendimento')->icon('heroicon-o-clipboard-document-list')->compact()->description($revision ? 'Planejamento em elaboração. A revisão liberada permanece vigente.' : 'Homologação com dados fictícios. Salvar o rascunho não autoriza a execução.')->schema([
                Select::make('customer_id')->label('Cliente')->options(fn () => $registrations->customers())
                    ->searchable()->required()->live()->disabled(fn (?WorkOrder $record) => $record !== null)->dehydrated()
                    ->belowContent($registrations->customer()->visible(fn () => ! $schema->getRecord()))
                    ->afterStateUpdated(function (Select $component, Set $set, Get $get, $state) {
                        // Use the displayed options so customer, tenant and assignment rules stay in sync.
                        foreach (['coordinator_membership_id', 'customer_contact_id', 'default_location_id'] as $field) {
                            $select = $component->getContainer()->getComponentByStatePath($field);
                            $set($field, filled($state) ? array_key_first($select->getOptions()) : null);
                        }

                        foreach (array_keys($get('items') ?? []) as $key) {
                            $set("items.$key.customer_location_id", null);
                            $set("items.$key.asset_ids", []);
                        }
                    }),
                Select::make('coordinator_membership_id')->tap($customerSelected)->label('Coordenador da OS')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Indique quem coordena o atendimento antes de liberar a OS.')->searchable()
                    ->options(fn (?WorkOrder $record) => self::coordinators(! Gate::allows('assign', WorkOrder::class), $revision ? ($record?->draftRevision?->coordinator_membership_id ?? $record?->coordinator_membership_id) : $record?->coordinator_membership_id)),
                Select::make('customer_contact_id')->tap($customerSelected)->label('Solicitante')->searchable()->disabled(fn (Get $get) => ! $get('customer_id'))
                    ->belowContent($registrations->contact())
                    ->options(fn (Get $get) => $registrations->contacts($get('customer_id'))),
                Select::make('default_location_kind')->tap($customerSelected)->label('Local previsto para os serviços')->helperText('Será usado nos itens que não tiverem local próprio.')->options(ExecutionLocation::OPTIONS)->live()
                    ->afterStateUpdated(function (Set $set) {
                        $set('default_location_id', null);
                        $set('default_location_name', null);
                    }),
                TextInput::make('default_location_name')->tap($customerSelected)->label('Outro local previsto para os serviços')->maxLength(255)->visible(fn (Get $get) => $get('default_location_kind') === 'other')->required(),
                Select::make('default_location_id')->tap($customerSelected)->label('Unidade ou instalação')->searchable()->disabled(fn (Get $get) => ! $get('customer_id'))
                    ->visible(fn (Get $get) => blank($get('default_location_kind')) || $get('default_location_kind') === 'customer_location')
                    ->belowContent($registrations->location())
                    ->options(fn (Get $get) => $registrations->locations($get('customer_id'), $commercialDraft?->default_location_id)),
                Textarea::make('direct_reason')->label(fn (?WorkOrder $record) => $record?->source_proposal_id ? 'Origem do atendimento' : 'Motivo do atendimento direto')->disabled($revision)->dehydrated()->required()->maxLength(10000)->rows(2)->columnSpanFull(),
                Textarea::make('customer_request')->tap($customerSelected)->label('Descrição ou referência da solicitação (opcional)')->rows(2)->maxLength(10000)->columnSpanFull()->visible(! $revision)->helperText('Registre a solicitação ou referência recebida antes da proposta comercial.'),
            ])->columns(2)->columnSpanFull(),
            self::items($registrations, $commercialDraft?->items->pluck('customer_location_id', 'id')->all() ?? [])->tap($customerSelected),
            Section::make('Planejamento')->tap($customerSelected)->compact()->icon('heroicon-o-calendar-days')->description('Antes de liberar, confira o coordenador, o escopo, os itens e a autorização aplicável.')->schema([
                DatePicker::make('expected_start_date')->label('Início previsto'),
                DatePicker::make('expected_delivery_date')->label('Entrega prevista'),
                TextInput::make('purchase_order_reference')->label('Nº ou referência do pedido do cliente')->maxLength(120),
                Textarea::make('scope')->label('Escopo do serviço')->rows(2)->maxLength(10000)->columnSpanFull(),
                OptionalSection::make('Observações', 'heroicon-o-pencil-square', ['notes'])->schema([
                    Textarea::make('notes')->label('Observações')->hiddenLabel()->rows(2)->maxLength(10000)->columnSpanFull(),
                ]),
            ])->columns(3)->columnSpanFull(),
        ]);
    }

    private static function items(RegistrationActions $registrations, array $existingLocations): Section
    {
        $services = $registrations->services();
        $compatible = fn (Get $get) => $registrations->compatibleTypes((int) $get('service_id'));

        $serviceSelected = Progressive::after('service_id');

        return Section::make('Itens e serviços')->icon('heroicon-o-queue-list')->compact()->description('Escolha o serviço e informe quais equipamentos serão atendidos.')
            ->schema([Repeater::make('items')->hiddenLabel()->defaultItems(0)->addActionLabel('Adicionar item')->reorderable(false)
                ->collapsible()
                ->itemLabel($registrations->serviceItemLabel(...))
                ->schema([
                    Hidden::make('id'),
                    Select::make('service_id')->label('Serviço')->options(fn () => $services->pluck('name', 'id'))->searchable()->required()->live()
                        ->belowContent($registrations->service())
                        ->afterStateUpdated(function (Set $set, Get $get, $state) use ($services, $compatible) {
                            $service = $services->get($state);
                            $set('asset_ids', []);
                            $types = $compatible($get);
                            $set('asset_type_id', $types->count() === 1 ? $types->keys()->first() : null);
                            $set('kind', $service && ! $service->requires_asset ? 'none' : 'type');
                            $set('planned_mode', $service?->execution_modes === ServiceExecutionMode::Both ? null : $service?->execution_modes?->value);
                        }),
                    Select::make('planned_mode')->label('Modalidade')->required()->options(function (Get $get) use ($services) {
                        $mode = $services->get($get('service_id'))?->execution_modes;

                        return ! $mode || $mode === ServiceExecutionMode::Both ? ['field' => 'Campo', 'laboratory' => 'Laboratório'] : [$mode->value => $mode->getLabel()];
                    }),
                    ToggleButtons::make('kind')->label('Como deseja adicionar os equipamentos?')->default('type')->required()->live()->inline()->columnSpanFull()
                        ->visible(fn (Get $get) => filled($get('service_id')))
                        ->options(fn (Get $get) => ['type' => 'Por tipo e quantidade', 'asset' => 'Selecionar equipamentos'] + ($services->get($get('service_id'))?->requires_asset === false ? ['none' => 'Sem equipamento'] : []))
                        ->helperText(fn (Get $get) => match ($get('kind')) {
                            'type' => 'Informe o tipo e a quantidade, sem identificar cada equipamento.',
                            'asset' => $get('../../customer_id') ? 'Selecione um ou mais equipamentos. Cada um terá seu próprio item na OS.' : 'Escolha o cliente da OS para consultar os equipamentos.',
                            default => null,
                        })
                        ->icons(['type' => 'heroicon-o-queue-list', 'asset' => 'heroicon-o-magnifying-glass', 'none' => 'heroicon-o-minus-circle'])
                        ->afterStateUpdated(function (Set $set) {
                            $set('asset_ids', []);
                            $set('quantity', 1);
                        }),
                    Select::make('asset_type_id')->label('Tipo de equipamento')->searchable()->options($compatible)
                        ->visible(fn (Get $get) => $get('service_id') && $get('kind') === 'type')->required(),
                    TextInput::make('quantity')->label('Quantidade')->default(1)->inputMode('decimal')->required()
                        ->visible(fn (Get $get) => $get('service_id') && $get('kind') !== 'asset')
                        ->dehydrateStateUsing(fn ($state) => str_replace(',', '.', (string) $state)),
                    Select::make('asset_ids')->label('Equipamentos do cliente')->multiple()->searchable()->columnSpanFull()
                        ->placeholder('Pesquise por nome, código, TAG ou série')
                        ->visible(fn (Get $get) => $get('service_id') && $get('kind') === 'asset')->required()
                        ->options(fn (Get $get) => $registrations->assets($get('../../customer_id'), (int) $get('service_id')))
                        ->belowContent($registrations->asset('../../customer_id', 'service_id', 'asset_type_id')),
                    Select::make('location_kind')->tap($serviceSelected)->label('Local previsto para este item')->options(fn (Get $get) => ['inherit' => 'Usar o local da OS'] + ExecutionLocation::OPTIONS
                        + ($get('location_kind') === 'asset_unlocated' ? ['asset_unlocated' => 'Equipamento sem localização'] : []))->default('inherit')->live()
                        ->afterStateUpdated(function (Set $set) {
                            $set('customer_location_id', null);
                            $set('location_name', null);
                        }),
                    TextInput::make('location_name')->tap($serviceSelected)->label('Outro local')->maxLength(255)->visible(fn (Get $get) => $get('location_kind') === 'other')->required(),
                    Select::make('customer_location_id')->tap($serviceSelected)->label('Instalação do cliente')->searchable()
                        ->visible(fn (Get $get) => blank($get('location_kind')) || $get('location_kind') === 'customer_location')
                        ->belowContent($registrations->location('../../customer_id'))
                        ->options(fn (Get $get) => $registrations->locations($get('../../customer_id'), $existingLocations[$get('id')] ?? null)),
                    OptionalSection::make('Descrição e observações', 'heroicon-o-pencil-square', ['description', 'notes'])->tap($serviceSelected)->columns(2)->schema([
                        TextInput::make('description')->label('Descrição')->placeholder('Usar nome do serviço')->maxLength(10000),
                        Textarea::make('notes')->label('Observações do item')->maxLength(10000)->rows(2),
                    ]),
                ])->columns(2)])->columnSpanFull();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->when(! Gate::allows('canViewDrafts', WorkOrder::class),
            fn (Builder $query) => $query->whereIn('operational_status', ['open', 'in_progress', 'completed']));
    }

    public static function activeOrders(Builder $query): Builder
    {
        return $query->whereIn('operational_status', [WorkOrderStatus::Open, WorkOrderStatus::InProgress]);
    }

    public static function withPendingDiscrepancies(Builder $query): Builder
    {
        return $query->whereHas('executionDiscrepancies', fn (Builder $discrepancy) => $discrepancy->where('status', '<>', 'resolved'));
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'coordinator.user', 'currentPlanningRevision.location', 'number']))
            ->columns([
                TextColumn::make('number.display_number')->label('Número')->weight('semibold')->placeholder('Sem número')->searchable()->visibleFrom('md'),
                TextColumn::make('customer.legal_name')->label('Cliente')->weight('semibold')->searchable()->wrap()
                    ->description(fn (WorkOrder $record) => view('filament.work-orders.description', ['order' => $record])),
                TextColumn::make('currentPlanningRevision.purchase_order_reference')->label('Pedido')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('currentPlanningRevision.location.name')->label('Local previsto')->color('gray')->placeholder('—')->wrap()->visibleFrom('xl'),
                TextColumn::make('coordinator.user.name')->label('Coordenador da OS')->color('gray')->placeholder('A definir')->wrap()->visibleFrom('lg'),
                TextColumn::make('currentPlanningRevision.expected_delivery_date')->label('Entrega')->date('d/m/Y')->placeholder('—')->visibleFrom('md'),
                TextColumn::make('operational_status')->label('Situação')->badge()->sortable(),
            ])->filters([
                SelectFilter::make('operational_status')->label('Situação')->options(WorkOrderStatus::class),
                Filter::make('active_orders')->label('OS liberadas ou em execução')->query(self::activeOrders(...)),
                Filter::make('pending_discrepancies')->label('Com divergências pendentes')->visible(fn () => Gate::allows(PermissionKey::WorkOrdersReconcile->value))
                    ->query(fn (Builder $query) => Gate::allows(PermissionKey::WorkOrdersReconcile->value) ? self::withPendingDiscrepancies($query) : $query),
                SelectFilter::make('customer_id')->label('Cliente')->searchable()->options(fn () => Customer::query()->orderBy('legal_name')->pluck('legal_name', 'id')),
                SelectFilter::make('coordinator_membership_id')->label('Coordenador da OS')->searchable()->options(fn () => self::coordinators()),
                Filter::make('mine')->label('Minhas OS')->query(fn (Builder $query) => $query->where(fn (Builder $q) => $q
                    ->where('coordinator_membership_id', app(TenantContext::class)->membership()->id)
                    ->orWhereHas('executionItems', fn (Builder $items) => $items->where('responsible_membership_id', app(TenantContext::class)->membership()->id)))),
                Filter::make('delivery')->schema([DatePicker::make('from')->label('Entrega a partir de'), DatePicker::make('until')->label('Entrega até')])
                    ->query(fn (Builder $query, array $data) => $query->whereHas('currentPlanningRevision', fn ($q) => $q->when($data['from'], fn ($q, $date) => $q->where('expected_delivery_date', '>=', $date))->when($data['until'], fn ($q, $date) => $q->where('expected_delivery_date', '<=', $date)))),
            ])->searchPlaceholder('Número, cliente ou pedido')->defaultSort('id', 'desc')->paginated([10, 25, 50])->enforcePaginationPageOptions()->loadingSkeleton()
            ->recordUrl(fn (WorkOrder $record) => self::getUrl('view', ['record' => $record]))
            ->recordActions([ActionGroup::make([ViewAction::make()->label('Abrir OS'), EditAction::make()->label('Editar rascunho')])])
            ->emptyStateHeading('Nenhuma ordem de serviço encontrada')->emptyStateDescription('Crie um rascunho de OS ou ajuste os filtros.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListWorkOrders::route('/'), 'create' => Pages\CreateWorkOrder::route('/create'), 'view' => Pages\ViewWorkOrder::route('/{record}'), 'edit' => Pages\EditWorkOrder::route('/{record}/edit'), 'execution-item' => Pages\ServiceExecutionItemPage::route('/{record}/itens-execucao/{item?}'), 'revision' => Pages\WorkOrderRevisionPage::route('/{record}/revisoes/{revision}')];
    }
}
