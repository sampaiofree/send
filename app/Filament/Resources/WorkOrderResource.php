<?php

namespace App\Filament\Resources;

use App\Actions\WorkOrders\RegisterWorkOrderAsset;
use App\Enums\AssetStatus;
use App\Enums\ServiceCompatibility;
use App\Enums\ServiceExecutionMode;
use App\Enums\WorkOrderStatus;
use App\Filament\Resources\WorkOrderResource\Pages;
use App\Filament\Support\FormErrors;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\CustomerLocation;
use App\Models\Service;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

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
        $locations = function ($customerId) {
            return CustomerLocation::query()->where('active', true)->where('customer_id', $customerId)->orderBy('name')->orderBy('id')->pluck('name', 'id');
        };

        return $schema->components([
            Section::make('OS direta')->description('Homologação com dados fictícios. Salvar o rascunho não autoriza a execução.')->schema([
                Select::make('customer_id')->label('Cliente')->options(fn () => Customer::query()->where('active', true)->orderBy('legal_name')->pluck('legal_name', 'id'))
                    ->searchable()->required()->live()->disabledOn('edit')->dehydrated()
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
                Select::make('coordinator_membership_id')->label('Responsável')->searchable()
                    ->options(fn (?WorkOrder $record) => self::coordinators(! Gate::allows('assign', WorkOrder::class), $record?->coordinator_membership_id)),
                Select::make('customer_contact_id')->label('Contato solicitante')->searchable()->disabled(fn (Get $get) => ! $get('customer_id'))
                    ->options(fn (Get $get) => CustomerContact::query()->where('customer_id', $get('customer_id'))->where('active', true)->orderBy('name')->orderBy('id')->pluck('name', 'id')),
                Select::make('default_location_id')->label('Endereço ou instalação')->searchable()->disabled(fn (Get $get) => ! $get('customer_id'))
                    ->options(fn (Get $get) => $locations($get('customer_id'))),
                Textarea::make('direct_reason')->label('Justificativa da OS direta')->required()->maxLength(10000)->rows(2)->columnSpanFull(),
            ])->columns(2)->columnSpanFull(),
            Section::make('Planejamento')->schema([
                DatePicker::make('expected_start_date')->label('Início previsto'),
                DatePicker::make('expected_delivery_date')->label('Entrega prevista'),
                TextInput::make('purchase_order_reference')->label('Pedido do cliente')->maxLength(120),
                Textarea::make('scope')->label('Escopo do serviço')->rows(2)->maxLength(10000)->columnSpanFull(),
                Textarea::make('notes')->label('Observações')->rows(2)->maxLength(10000)->columnSpanFull(),
            ])->columns(3)->columnSpanFull(),
            self::items($locations),
        ]);
    }

    private static function items(\Closure $locations): Section
    {
        // Share catalog lookups across all repeater rows in this schema only.
        $services = Service::query()->where('active', true)->with('assetTypeLinks')->orderBy('name')->get()->keyBy('id');
        $types = AssetType::query()->where('active', true)->orderBy('name')->pluck('name', 'id');
        $compatible = function (Get $get) use ($services, $types) {
            $service = $services->get($get('service_id'));
            if (! $service) {
                return collect();
            }

            return $service->compatibility_mode === ServiceCompatibility::All ? $types : $types->only($service->assetTypeLinks->pluck('asset_type_id')->all());
        };
        $assets = [];
        $places = [];

        return Section::make('Itens e serviços')->description('Escolha o serviço e informe quais equipamentos serão atendidos.')
            ->schema([Repeater::make('items')->hiddenLabel()->defaultItems(0)->addActionLabel('Adicionar item')->reorderable(false)
                ->itemLabel(fn (array $state) => $services->get($state['service_id'] ?? null)?->name ?? 'Novo item')
                ->schema([
                    Hidden::make('id'),
                    Select::make('service_id')->label('Serviço')->options($services->pluck('name', 'id'))->searchable()->required()->live()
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
                        ->options(fn (Get $get) => ['type' => 'Por quantidade', 'asset' => 'Selecionar equipamentos'] + ($services->get($get('service_id'))?->requires_asset === false ? ['none' => 'Sem equipamento'] : []))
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
                        ->options(function (Get $get) use (&$assets, $compatible) {
                            $customer = $get('../../customer_id');
                            $assets[$customer] ??= Asset::query()->where('customer_id', $customer)->where('status', AssetStatus::Active)->orderBy('internal_code')->get(['id', 'asset_type_id', 'internal_code', 'tag', 'name', 'serial_number']);

                            return $assets[$customer]->whereIn('asset_type_id', $compatible($get)->keys())->mapWithKeys(fn ($asset) => [$asset->id => implode(' · ', array_filter($asset->only('internal_code', 'name', 'tag', 'serial_number')))]);
                        })
                        ->belowContent(Action::make('registerAsset')->label('Cadastrar novo equipamento')->link()->icon('heroicon-m-plus')
                            ->visible(fn (Get $get) => $get('../../customer_id') && $get('kind') === 'asset' && $get('service_id'))
                            ->authorize(fn () => Gate::allows('create', Asset::class))
                            ->slideOver()->modalWidth(Width::ThreeExtraLarge)->modalHeading('Cadastrar equipamento')
                            ->modalDescription('Ao salvar, o equipamento ficará no cadastro do cliente, mesmo que você descarte o rascunho da OS.')
                            ->modalSubmitActionLabel('Salvar e selecionar')->closeModalByClickingAway(false)->unsavedChangesAlert()
                            ->schema(fn (Schema $schema, Get $get) => AssetResource::basicForm(
                                $schema->model(Asset::class),
                                (int) $get('../../customer_id'),
                                $compatible($get)->all(),
                                $get('asset_type_id'),
                            ))
                            ->action(function (Get $get, Set $set, Schema $schema, array $data, $livewire) use (&$assets) {
                                $customer = (int) $get('../../customer_id');
                                try {
                                    $asset = app(RegisterWorkOrderAsset::class)->execute(Filament::auth()->user(), $livewire->getRecord(), $customer, (int) $get('service_id'), $data);
                                } catch (ValidationException $failure) {
                                    throw FormErrors::forSchema($failure, $schema);
                                }
                                unset($assets[$customer]);
                                $set('asset_ids', [...($get('asset_ids') ?? []), $asset->id]);
                                Notification::make()->success()->title('Equipamento cadastrado e selecionado')->send();
                            })),
                    Select::make('customer_location_id')->label('Local do item')->placeholder('Usar local da OS')->searchable()->options(function (Get $get) use (&$places, $locations) {
                        $customer = $get('../../customer_id');

                        return $places[$customer] ??= $locations($customer);
                    }),
                    TextInput::make('description')->label('Descrição')->placeholder('Usar nome do serviço')->maxLength(10000),
                    Textarea::make('notes')->label('Observações do item')->maxLength(10000)->rows(1),
                ])->columns(2)])->columnSpanFull();
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'coordinator.user', 'initialRevision.location', 'number']))
            ->columns([
                TextColumn::make('number.display_number')->label('Número')->placeholder('Sem número')->searchable()->visibleFrom('md'),
                TextColumn::make('customer.legal_name')->label('Cliente')->searchable()->wrap()
                    ->description(fn (WorkOrder $record) => view('filament.work-orders.description', ['order' => $record])),
                TextColumn::make('initialRevision.purchase_order_reference')->label('Pedido')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('initialRevision.location.name')->label('Local')->placeholder('—')->wrap()->visibleFrom('xl'),
                TextColumn::make('coordinator.user.name')->label('Responsável')->placeholder('A definir')->wrap()->visibleFrom('lg'),
                TextColumn::make('initialRevision.expected_delivery_date')->label('Entrega')->date('d/m/Y')->placeholder('—')->visibleFrom('md'),
                TextColumn::make('operational_status')->label('Situação')->badge()->sortable(),
            ])->filters([
                SelectFilter::make('operational_status')->label('Situação')->options(WorkOrderStatus::class),
                SelectFilter::make('customer_id')->label('Cliente')->searchable()->options(fn () => Customer::query()->orderBy('legal_name')->pluck('legal_name', 'id')),
                SelectFilter::make('coordinator_membership_id')->label('Responsável')->searchable()->options(fn () => self::coordinators()),
                Filter::make('mine')->label('Minhas OS')->query(fn (Builder $query) => $query->where('coordinator_membership_id', app(TenantContext::class)->membership()->id)),
                Filter::make('delivery')->schema([DatePicker::make('from')->label('Entrega a partir de'), DatePicker::make('until')->label('Entrega até')])
                    ->query(fn (Builder $query, array $data) => $query->whereHas('initialRevision', fn ($q) => $q->when($data['from'], fn ($q, $date) => $q->where('expected_delivery_date', '>=', $date))->when($data['until'], fn ($q, $date) => $q->where('expected_delivery_date', '<=', $date)))),
            ])->searchPlaceholder('Número, cliente ou pedido')->defaultSort('id', 'desc')->paginated([10, 25, 50])->enforcePaginationPageOptions()->loadingSkeleton()
            ->recordUrl(fn (WorkOrder $record) => self::getUrl('view', ['record' => $record]))
            ->recordActions([ActionGroup::make([ViewAction::make()->label('Conferir'), EditAction::make()->label('Editar rascunho')])])
            ->emptyStateHeading('Nenhuma ordem de serviço encontrada')->emptyStateDescription('Crie uma OS direta ou ajuste os filtros.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListWorkOrders::route('/'), 'create' => Pages\CreateWorkOrder::route('/create'), 'view' => Pages\ViewWorkOrder::route('/{record}'), 'edit' => Pages\EditWorkOrder::route('/{record}/edit')];
    }
}
