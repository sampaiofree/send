<?php

namespace App\Filament\Resources\ServiceCaseResource\Pages;

use App\Actions\Executions\ExecutionRegistration;
use App\Actions\Executions\LinkExecutionAsset;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\ServiceCases\ItemEquipment;
use App\Enums\ExecutionItemStatus;
use App\Enums\ServiceExecutionMode;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\ExecutionConflict;
use App\Filament\Support\FormErrors;
use App\Filament\Support\RegistrationActions;
use App\Models\CustomerLocation;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevisionItem;
use App\Services\ServiceCases\EquipmentMode;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

trait StartsService
{
    #[Url(as: 'responsavelExecucao')]
    public string $executionResponsible = '';

    #[Url(as: 'filtro')]
    public string $executionFilter = 'all';

    #[Url(as: 'busca')]
    public string $executionSearch = '';

    #[Url(as: 'paginaExecucao')]
    public int $executionPage = 1;

    public function updatedExecutionResponsible(): void
    {
        $this->executionPage = 1;
    }

    public function updatedExecutionFilter(): void
    {
        $this->executionPage = 1;
    }

    public function updatedExecutionSearch(): void
    {
        $this->executionPage = 1;
    }

    public function linkExecutionAssetAction(): Action
    {
        return DrawerDiscard::protect(Action::make('linkExecutionAsset')->label('Vincular equipamento')->slideOver(), 'Descartar alterações?', 'A seleção será descartada. O equipamento já cadastrado permanecerá no atendimento.', 'Descartar', 'discardExecutionAsset')
            ->modalWidth(Width::Large)->modalSubmitActionLabel('Vincular equipamento')
            ->authorize(fn () => ($order = $this->record->workOrder) && Gate::allows('recordExecution', $order))
            ->schema(function (array $arguments) {
                $order = $this->record->workOrder;
                $line = $order->releasedRevision->items()->findOrFail($arguments['line']);
                $registration = new RegistrationActions(new ExecutionRegistration($order));

                return [
                    Hidden::make('service_id')->default($line->service_id)->dehydrated(false),
                    $this->executionEquipmentSelect($registration, $order, $line, true)
                        ->label('Equipamento para '.$line->description)
                        ->helperText('O vínculo não inicia o serviço nem registra o recebimento.'),
                ];
            })
            ->action(function (array $arguments, array $data) {
                try {
                    app(LinkExecutionAsset::class)->execute(auth()->user(), $this->record->workOrder, $arguments['line'], $data['asset_id']);
                    $this->refreshCaseSummary();
                    $this->dispatch('case-equipment-changed');
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
            })->successNotificationTitle('Equipamento vinculado');
    }

    private function executionEquipmentSelect(RegistrationActions $registration, WorkOrder $order, ?WorkOrderRevisionItem $line, bool $unlinked): Select
    {
        $select = Select::make('asset_id')->label('Equipamento')->placeholder('Busque por nome, TAG, série ou código')
            ->live()->searchable()->required()
            ->options(function (Get $get) use ($registration, $order, $line, $unlinked) {
                $serviceId = $line?->service_id ?? $get->integer('service_id');
                $assets = $registration->assets($order->customer_id, $serviceId);
                if ($line?->asset_type_id) {
                    $assets = $assets->filter(fn ($label, $id) => $registration->assetTypeId($order->customer_id, $id) === $line->asset_type_id);
                }
                if ($line) {
                    $used = $order->executionItems()->where('service_id', $serviceId)->where('status', '!=', ExecutionItemStatus::Cancelled)->pluck('asset_id');
                    $assets = $assets->except($used->filter()->all());
                    if ($unlinked) {
                        $peers = $order->releasedRevision->items()->where('service_id', $serviceId)->with('equipmentLinks')->get();
                        $assets = $assets->except($peers->flatMap(fn ($peer) => $peer->equipmentLinks->pluck('asset_id')->push($peer->asset_id))->filter()->all());
                        $modes = EquipmentMode::forDocument($order->releasedRevision);
                        $inCustody = $line->planned_mode === 'field' ? EquipmentMode::inCustody($assets->keys()->all()) : [];
                        $assets = $assets->filter(fn ($label, $id) => EquipmentMode::allows($modes[$id] ?? null, $line->planned_mode, isset($inCustody[$id])));
                    } else {
                        return $assets->only($line->equipmentLinks->pluck('asset_id')->push($line->asset_id)->filter()->all());
                    }
                }
                $received = $order->custodyEvents()->latestPerAssetAndOrder()->where('event_type', '!=', 'returned')->pluck('asset_id');

                return $assets->only($received->all())->map(fn ($name) => 'Recebido · '.$name)->union($assets);
            });

        return $unlinked ? $select->belowContent($registration->asset(fn () => $order->customer_id, 'service_id')) : $select->disabled()->dehydrated();
    }

    public function startServiceAction(): Action
    {
        return DrawerDiscard::protect(Action::make('startService')->label('Iniciar serviço')->slideOver(), 'Descartar início do serviço?', 'Os dados deste formulário serão descartados. O equipamento cadastrado permanecerá no atendimento.', 'Descartar', 'discardStartService')
            ->modalWidth(Width::TwoExtraLarge)
            ->modalHeading('Iniciar serviço')->modalSubmitActionLabel('Iniciar serviço')
            ->modalDescription(fn () => 'Técnico responsável · '.auth()->user()->name)
            ->authorize(fn () => ($order = $this->record->workOrder) && Gate::allows('recordExecution', $order))
            ->fillForm(function (array $arguments) {
                $line = isset($arguments['line']) ? $this->record->workOrder->releasedRevision->items()->findOrFail($arguments['line']) : null;
                $location = $line?->planning_snapshot['location'] ?? [];

                return ['key' => (string) Str::uuid(), 'corrects_item_id' => $arguments['correction'] ?? null, 'additional' => $arguments['additional'] ?? false, 'planned_item_id' => $line?->id, 'service_id' => $line?->service_id, 'asset_id' => $arguments['asset'] ?? $line?->asset_id, 'mode' => $line?->planned_mode, 'location_kind' => $location['kind'] ?? null, 'customer_location_id' => $location['id'] ?? null, 'location_name' => ($location['kind'] ?? null) === 'other' ? $location['name'] : null, 'quantity' => $arguments['quantity'] ?? 1, 'started_at' => now(app(TenantContext::class)->tenant()->timezone)->format('Y-m-d H:i:s')];
            })
            ->schema(function (array $arguments) {
                $order = $this->record->workOrder;
                $registration = new RegistrationActions(new ExecutionRegistration($order));
                $additional = ! empty($arguments['additional']);
                $line = $additional ? null : $order->releasedRevision->items()->findOrFail($arguments['line']);
                $service = fn (Get $get) => $line?->service_id ?? $get('service_id');
                $physical = fn (Get $get) => $line?->requiresEquipment() ?? $registration->services()->get($service($get))?->requires_asset;
                $selected = fn (Get $get) => filled($service($get));
                $unlinked = ! $line?->asset_id && empty($arguments['asset']);

                return [
                    Hidden::make('key'), Hidden::make('corrects_item_id'), Hidden::make('additional'),
                    Select::make('planned_item_id')->label('Serviço previsto')->visible(! $additional)
                        ->options($line ? [$line->id => $line->description] : [])
                        ->disabled()->dehydrated()->helperText($line?->technical_instructions),
                    $line ? Hidden::make('service_id')->default($line->service_id)
                        : Select::make('service_id')->label('Serviço adicional')->searchable()->required()->live()
                            ->options(fn () => $registration->services()->pluck('name', 'id'))->afterStateUpdated(fn (Set $set) => $set('asset_id', null))
                            ->helperText('Não consome saldo. Confirme a autorização antes de executar.'),
                    $this->executionEquipmentSelect($registration, $order, $line, $unlinked)
                        ->visible(fn (Get $get) => $selected($get) && (! $line || $physical($get) || ItemEquipment::allowsEquipment($line)))
                        ->required($physical),
                    ExecutionConflict::field($order),
                    TextInput::make('quantity')->label('Quantidade')->required()->default(1)->numeric()->minValue(0.001)->visible(fn (Get $get) => $selected($get) && ! $physical($get) && blank($get('asset_id'))),
                    Grid::make(['sm' => 2])->visible($selected)->schema([
                        Select::make('mode')->label('Modalidade')->required()->live()->options(ServiceExecutionMode::SINGLE_OPTIONS)->afterStateUpdated(function (Set $set) {
                            $set('location_kind', null);
                            $set('customer_location_id', null);
                            $set('location_name', null);
                        }),
                        Select::make('location_kind')->label('Local')->required()->live()->options(fn (Get $get) => ($get('mode') === 'field' ? ['customer_location' => 'Instalação do cliente'] : ['own_laboratory' => 'Laboratório próprio']) + ['other' => 'Outro local']),
                    ]),
                    Select::make('customer_location_id')->label('Instalação')->options(fn () => CustomerLocation::where('customer_id', $order->customer_id)->where('active', true)->pluck('name', 'id'))->required()->visible(fn (Get $get) => $get('location_kind') === 'customer_location'),
                    TextInput::make('location_name')->label('Nome do local')->required()->visible(fn (Get $get) => $get('location_kind') === 'other'),
                    DateTimePicker::make('started_at')->label('Início real')->required()->seconds(false)->format('Y-m-d H:i:s'),
                    Textarea::make('difference_reason')->visible($selected)->label(fn (Get $get) => $get('additional') ? 'Motivo do serviço adicional' : 'Justificativa de alteração')->rows(2)->required(fn (Get $get) => $get('additional')),
                ];
            })->action(function (array $arguments, array $data) {
                $order = $this->record->workOrder;
                $data['additional'] = ! empty($arguments['additional']);
                $line = $data['additional'] ? null : $order->releasedRevision->items()->findOrFail($arguments['line']);
                $data['planned_item_id'] = $line?->id;
                if ($line) {
                    $data['service_id'] = $line->service_id;
                    if ($asset = $line->asset_id ?? $arguments['asset'] ?? null) {
                        $data['asset_id'] = $asset;
                    }
                }
                try {
                    $item = app(RecordExecutionItem::class)->create(auth()->user(), $order, $data['key'], ['status' => 'in_progress'] + $data + ['quantity' => 1]);
                } catch (ValidationException $e) {
                    throw FormErrors::forSchema($e, $this->getMountedActionSchema());
                }
                $this->redirect(WorkOrderResource::getUrl('execution-item', ['record' => $order, 'item' => $item->id, 'responsavelExecucao' => $this->executionResponsible, 'filtro' => $this->executionFilter, 'busca' => $this->executionSearch, 'paginaExecucao' => $this->executionPage]));
            });
    }
}
