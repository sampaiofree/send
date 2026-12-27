<?php

namespace App\Filament\Resources;

use App\Actions\WorkOrders\WorkOrderRegistration;
use App\Enums\PermissionKey;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\WorkOrderResource\Pages;
use App\Filament\Support\CaseItemFields;
use App\Filament\Support\CaseItemsSection;
use App\Filament\Support\CatalogFields;
use App\Filament\Support\EditableItems;
use App\Filament\Support\ItemModes;
use App\Filament\Support\OptionalSection;
use App\Filament\Support\Progressive;
use App\Filament\Support\RegistrationActions;
use App\Models\Customer;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use App\Services\Authorization\PermissionResolver;
use App\Services\Locations\ExecutionLocation;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class WorkOrderResource extends Resource
{
    public const AWAITING_EXECUTION = [WorkOrderStatus::AwaitingOpening, WorkOrderStatus::Planning, WorkOrderStatus::Open];

    protected static ?string $model = WorkOrder::class;

    protected static ?string $modelLabel = 'ordem de serviço';

    protected static ?string $navigationLabel = 'Ordens de serviço';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Ordens de serviço';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    public static function activeMembers(): array
    {
        return self::memberOptions(TenantMembership::query()->where('tenant_id', app(TenantContext::class)->tenantId())->withActiveAccess());
    }

    public static function coordinators(?int $current = null): array
    {
        $query = app(PermissionResolver::class)->membersWith(PermissionKey::WorkOrdersManage);
        if (! Gate::allows('assign', WorkOrder::class)) {
            $self = Gate::allows(PermissionKey::WorkOrdersManage->value) ? app(TenantContext::class)->membership()->id : null;
            $query->whereKey(array_filter([$current, $self]));
        }

        return self::memberOptions($query);
    }

    private static function memberOptions(Builder $query): array
    {
        return $query->with('user')->orderBy('id')->get()->mapWithKeys(fn (TenantMembership $m) => [$m->id => $m->user->name])->sort()->all();
    }

    public static function form(Schema $schema): Schema
    {
        return self::planningForm($schema);
    }

    public static function planningForm(Schema $schema, bool $revision = false, array $prefix = []): Schema
    {
        $record = $schema->getRecord();
        $embedded = ! empty($schema->getLivewire()->orderCaseId);
        $customerSelected = Progressive::after('customer_id');

        $coordinator = Select::make('coordinator_membership_id')->tap($customerSelected)->label('Coordenador da OS')->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Podem coordenar a OS o proprietário e os usuários com a permissão Preparar ordens de serviço.')->searchable()
            ->options(fn (?WorkOrder $record) => self::coordinators($revision ? ($record?->draftRevision?->coordinator_membership_id ?? $record?->coordinator_membership_id) : $record?->coordinator_membership_id));
        $reason = Textarea::make('direct_reason')->label(fn (?WorkOrder $record) => $record?->source_proposal_id ? 'Origem do atendimento' : 'Motivo do atendimento direto')->disabled($revision)->dehydrated()->required()->maxLength(10000)->rows(2)->columnSpanFull();
        $request = Textarea::make('customer_request')->tap($customerSelected)
            ->label($embedded ? 'Referência da solicitação' : 'Descrição ou referência da solicitação (opcional)')
            ->rows($embedded ? 1 : 2)->maxLength(10000)->columnSpanFull()->visible(! $revision)
            ->hintAction(Action::make('requestReferenceHelp')->label('Como preencher a referência da solicitação')
                ->icon('heroicon-o-question-mark-circle')->iconButton()->color('gray')
                ->tooltip('Informe uma referência para localizar a solicitação original, como o número do protocolo, o número do chamado ou o assunto do e-mail. Se não houver referência, deixe o campo em branco.')
                ->livewireClickHandlerEnabled(false));
        $scope = Textarea::make('scope')->label('Escopo do serviço')->rows(2)->maxLength(10000)->columnSpanFull();
        $notes = Textarea::make('notes')->label('Observações')->hiddenLabel()->rows(2)->maxLength(10000)->columnSpanFull();
        $dates = [
            DatePicker::make('expected_start_date')->label('Início previsto'),
            DatePicker::make('expected_delivery_date')->label('Entrega prevista'),
            TextInput::make('purchase_order_reference')->label($embedded ? 'Pedido do cliente' : 'Nº ou referência do pedido do cliente')->maxLength(120)
                ->hintAction(Action::make('customerOrderHelp')->label('Como preencher o pedido do cliente')
                    ->icon('heroicon-o-question-mark-circle')->iconButton()->color('gray')
                    ->tooltip('Informe o número da ordem de compra emitida pelo cliente, como OC-2026-015. Se ainda não recebeu a ordem, deixe o campo em branco.')
                    ->livewireClickHandlerEnabled(false)),
        ];

        if ($embedded) {
            return $schema->components([
                Hidden::make('customer_id'),
                Section::make('Planejamento operacional')->compact()->icon('heroicon-o-calendar-days')
                    ->schema([
                        $coordinator, ...$dates,
                        $request,
                        ...($record->source_proposal_id ? [] : [$reason]),
                    ])->columns(['md' => 2, 'xl' => 4])->columnSpanFull(),
                View::make('filament.service-cases.order-items')->columnSpanFull()
                    ->visible(fn ($livewire) => filled($livewire->orderSummary))
                    ->viewData(fn ($livewire) => $livewire->orderSummary),
                ...($record->source_proposal_id ? [] : [$scope]),
                Section::make('Observações')->compact()->icon('heroicon-o-pencil-square')
                    ->schema([$notes])->columnSpanFull(),
            ]);
        }

        $registrations = new RegistrationActions(new WorkOrderRegistration($record, $revision));
        $commercialDraft = $record?->source_proposal_id ? $record->draftRevision : null;
        $contact = Select::make('customer_contact_id')->tap($customerSelected)->label('Solicitante')->searchable()->disabled(fn (Get $get) => ! $get('customer_id'))
            ->belowContent($registrations->contact('customer_id'))
            ->options(fn (Get $get) => $registrations->contacts($record?->customer_id ?? $get('customer_id')));
        $locations = [
            Select::make('default_location_kind')->tap($customerSelected)->label('Local previsto para os serviços')->helperText('Será usado nos itens que não tiverem local próprio.')->options(ExecutionLocation::OPTIONS)->live()
                ->afterStateUpdated(function (Set $set) {
                    $set('default_location_id', null);
                    $set('default_location_name', null);
                }),
            TextInput::make('default_location_name')->tap($customerSelected)->label('Outro local previsto para os serviços')->maxLength(255)->visible(fn (Get $get) => $get('default_location_kind') === 'other')->required(),
            Select::make('default_location_id')->tap($customerSelected)->label('Unidade ou instalação')->searchable()->disabled(fn (Get $get) => ! $get('customer_id'))
                ->visible(fn (Get $get) => blank($get('default_location_kind')) || $get('default_location_kind') === 'customer_location')
                ->belowContent($registrations->location('customer_id'))
                ->options(fn (Get $get) => $registrations->locations($record?->customer_id ?? $get('customer_id'), $commercialDraft?->default_location_id)),
        ];

        return $schema->components([
            ...$prefix,
            Section::make($revision ? 'Dados da revisão' : 'Dados do atendimento')->icon('heroicon-o-clipboard-document-list')->compact()->description($revision ? 'Planejamento em elaboração. A revisão liberada permanece vigente.' : 'Salvar o planejamento não autoriza a execução.')->schema([
                Select::make('customer_id')->label('Cliente')->options(fn () => $registrations->customers())->disabled()->dehydrated()->required(),
                ItemModes::header($registrations->services(), 'order'),
                $coordinator,
                $contact,
                ...$locations,
                $reason,
                $request,
            ])->columns(2)->columnSpanFull(),
            self::items($registrations, $commercialDraft?->items->pluck('customer_location_id', 'id')->all() ?? [])->tap($customerSelected),
            Section::make('Planejamento')->tap($customerSelected)->compact()->icon('heroicon-o-calendar-days')->description('Antes de liberar, confira o coordenador, o escopo, os itens e a autorização aplicável.')->schema([
                ...$dates,
                $scope,
                OptionalSection::make('Observações', 'heroicon-o-pencil-square', ['notes'])->schema([
                    $notes,
                ]),
            ])->columns(3)->columnSpanFull(),
        ]);
    }

    private static function items(RegistrationActions $registrations, array $existingLocations): Section
    {
        $services = $registrations->services();
        $compatible = fn (Get $get) => $registrations->compatibleTypes((int) $get('service_id'));

        $serviceSelected = Progressive::after('service_id');

        return CaseItemsSection::make()->compact()->columnSpanFull()->schema([
            EditableItems::make('items')->label('Itens e serviços')->defaultItems(0)
                ->itemTable('order', $services, [
                    Hidden::make('id'),
                    Select::make('service_id')->tap(CatalogFields::searchable(...))->label('Serviço')->options(fn () => $services->pluck('name', 'id'))->required()->live()
                        ->belowContent([$registrations->plannedClassification(), $registrations->service()])
                        ->afterStateUpdated(function (Set $set, Get $get, $state) use ($services) {
                            $service = $services->get($state);
                            $set('asset_ids', []);
                            $set('asset_type_id', $service?->soleAssetTypeId());
                            $set('kind', $service && ! $service->requires_asset ? 'none' : 'type');
                            ItemModes::serviceChanged($get, $set, $service, 'order');
                        }),
                    ...ItemModes::fields($services, 'order'),
                    ToggleButtons::make('kind')->label('Como deseja adicionar os equipamentos?')->default('type')->required()->live()->inline()->columnSpanFull()
                        ->visible(fn (Get $get) => filled($get('service_id')))
                        ->options(fn (Get $get) => [
                            ...($services->get($get('service_id'))?->requires_asset === false ? ['none' => 'Identificar depois'] : []),
                            'type' => 'Por tipo e quantidade', 'asset' => 'Selecionar equipamentos',
                        ])
                        ->helperText(fn (Get $get) => match ($get('kind')) {
                            'type' => 'Informe a quantidade. O tipo é opcional.',
                            'asset' => $get('../../customer_id') ? 'Vincule até a quantidade contratada nesta linha.' : 'Escolha o cliente da OS para consultar os equipamentos.',
                            default => null,
                        })
                        ->icons(CaseItemFields::EQUIPMENT_ICONS)->extraAttributes(['class' => 'send-choice send-equipment-choice'])
                        ->afterStateUpdated(function (Set $set) {
                            $set('asset_ids', []);
                            $set('asset_type_id', null);
                        }),
                    Select::make('asset_type_id')->tap(CatalogFields::searchable(...))->label('Tipo de equipamento')->belowContent($registrations->assetType(service: 'service_id'))->options($compatible)
                        ->visible(fn (Get $get) => $get('service_id') && $get('kind') === 'type'),
                    TextInput::make('quantity')->label('Quantidade')->default(1)->inputMode('decimal')->required()
                        ->visible(fn (Get $get) => $get('service_id'))
                        ->dehydrateStateUsing(fn ($state) => str_replace(',', '.', (string) $state)),
                    Select::make('asset_ids')->tap(CatalogFields::searchable(...))->label('Equipamentos do cliente')->multiple()->columnSpanFull()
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
                ], ['quantity' => 'Qtd.']),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->when(! Gate::allows('canViewDrafts', WorkOrder::class),
            fn (Builder $query) => $query->whereNotNull('current_released_revision_id'));
    }

    public static function activeOrders(Builder $query): Builder
    {
        return $query->whereIn('operational_status', [WorkOrderStatus::Open, WorkOrderStatus::InProgress]);
    }

    public static function statusOptions(bool $drafts): array
    {
        $options = ['awaiting_execution' => 'Aguardando execução'];
        foreach (WorkOrderStatus::cases() as $status) {
            if ($drafts || ! $status->isBeforeRelease()) {
                $options[$status->value] = $status->getLabel();
            }
        }

        return $options;
    }

    public static function filterStatus(Builder $query, string $status): Builder
    {
        return match ($status) {
            'awaiting_execution' => $query->whereIn('operational_status', self::AWAITING_EXECUTION),
            'active' => self::activeOrders($query),
            default => $query->where('operational_status', $status),
        };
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
                SelectFilter::make('operational_status')->label('Situação')
                    ->options(fn () => self::statusOptions(Gate::allows('canViewDrafts', WorkOrder::class)))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, self::filterStatus(...))),
                Filter::make('active_orders')->label('OS liberadas ou em execução')->query(self::activeOrders(...)),
                Filter::make('pending_discrepancies')->label('Com divergências pendentes')->visible(fn () => Gate::allows(PermissionKey::WorkOrdersReconcile->value))
                    ->query(fn (Builder $query) => Gate::allows(PermissionKey::WorkOrdersReconcile->value) ? self::withPendingDiscrepancies($query) : $query),
                SelectFilter::make('customer_id')->label('Cliente')->searchable()->options(fn () => Customer::query()->orderBy('legal_name')->pluck('legal_name', 'id')),
                SelectFilter::make('coordinator_membership_id')->label('Coordenador da OS')->searchable()->options(fn () => self::activeMembers()),
                Filter::make('mine')->label('Minhas OS')->query(fn (Builder $query) => $query->where(fn (Builder $q) => $q
                    ->where('coordinator_membership_id', app(TenantContext::class)->membership()->id)
                    ->orWhereHas('executionItems', fn (Builder $items) => $items->where('queued', false)->where('status', '!=', 'cancelled')->where('responsible_membership_id', app(TenantContext::class)->membership()->id)))),
                Filter::make('delivery')->schema([DatePicker::make('from')->label('Entrega a partir de'), DatePicker::make('until')->label('Entrega até')])
                    ->query(fn (Builder $query, array $data) => $query->whereHas('currentPlanningRevision', fn ($q) => $q->when($data['from'], fn ($q, $date) => $q->where('expected_delivery_date', '>=', $date))->when($data['until'], fn ($q, $date) => $q->where('expected_delivery_date', '<=', $date)))),
            ])->searchPlaceholder('Número, cliente ou pedido')->defaultSort('id', 'desc')->paginated([10, 25, 50])->enforcePaginationPageOptions()->loadingSkeleton()
            ->recordUrl(fn (WorkOrder $record) => self::getUrl('view', ['record' => $record]))
            ->recordActions([ActionGroup::make([ViewAction::make()->label('Consultar OS'), EditAction::make()->label('Editar planejamento')])])
            ->emptyStateHeading('Nenhuma ordem de serviço encontrada')->emptyStateDescription('Confira os filtros ou o aceite da proposta.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListWorkOrders::route('/'), 'view' => Pages\ViewWorkOrder::route('/{record}'), 'edit' => Pages\EditWorkOrder::route('/{record}/edit'), 'execution-item' => Pages\ServiceExecutionItemPage::route('/{record}/itens-execucao/{item?}'), 'revision' => Pages\WorkOrderRevisionPage::route('/{record}/revisoes/{revision}')];
    }
}
