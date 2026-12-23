<?php

namespace App\Filament\Resources\AssetCustodyEventResource;

use App\Actions\Custody\CustodyRegistration;
use App\Enums\AssetCustodyEventType;
use App\Filament\Resources\AssetCustodyEventResource as Receipts;
use App\Filament\Support\CatalogFields;
use App\Filament\Support\DrawerDiscard;
use App\Filament\Support\Progressive;
use App\Filament\Support\RegistrationActions;
use App\Models\Asset;
use App\Models\AssetCustodyEvent;
use App\Models\CustomerRequest;
use App\Models\WorkOrder;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class ReceiveEquipment
{
    public static function make(CustomerRequest|WorkOrder|null $fixedSource = null): Action
    {
        $chooseRequest = ! $fixedSource && Gate::allows('viewAny', CustomerRequest::class);
        $context = static function (Get $get) use ($fixedSource, $chooseRequest) {
            if ($fixedSource) {
                return $fixedSource;
            }
            $source = $chooseRequest && $get('origin') === 'request'
                ? CustomerRequest::query()->find((int) $get('customer_request_id'))
                : WorkOrder::query()->find((int) $get('work_order_id'));

            return $source && Gate::allows('receive', $source) ? $source : null;
        };

        return DrawerDiscard::protect(Action::make('receive')->label('Registrar recebimento')->icon('heroicon-m-plus')
            ->authorize(fn () => $fixedSource ? Gate::allows('receive', $fixedSource) : Gate::allows('create', AssetCustodyEvent::class))
            ->slideOver()->extraModalWindowAttributes(['novalidate' => true])->modalWidth(Width::TwoExtraLarge)->modalHeading('Registrar recebimento')
            ->modalDescription(fn () => match (true) {
                $fixedSource instanceof WorkOrder => Receipts::orderLabel($fixedSource),
                $fixedSource instanceof CustomerRequest => 'Solicitação #'.$fixedSource->id.' · '.$fixedSource->customer->legal_name,
                default => 'Antes do aceite, use a solicitação.',
            })
            ->modalSubmitActionLabel('Registrar recebimento'),
            'Descartar recebimento?', 'Os dados do recebimento ainda não salvo serão perdidos.', 'Descartar', 'discardReceipt')
            ->fillForm(function ($livewire) use ($chooseRequest, $fixedSource) {
                $filters = $fixedSource ? [] : $livewire->tableFilters;
                $order = filled($filters['work_order_id']['value'] ?? null) ? WorkOrder::query()->find((int) $filters['work_order_id']['value']) : null;
                $source = $chooseRequest && filled($filters['customer_request_id']['value'] ?? null)
                    ? CustomerRequest::query()->awaitingReceipt()->find((int) $filters['customer_request_id']['value']) : null;
                $orderId = $order && Gate::allows('receive', $order) ? $order->id : null;

                return [
                    'registration_key' => (string) Str::uuid(),
                    'occurred_at' => now(app(TenantContext::class)->tenant()->timezone)->format('Y-m-d H:i:s'),
                    'origin' => $chooseRequest && ! $orderId ? 'request' : 'order',
                    'work_order_id' => $orderId, 'customer_request_id' => $source?->id,
                ];
            })->schema([
                ToggleButtons::make('origin')->label('Vincular recebimento a')->options(['request' => 'Solicitação', 'order' => 'Ordem de serviço'])
                    ->inline()->visible($chooseRequest)->required()->live()->afterStateUpdated(fn (Set $set) => $set('asset_ids', [])),
                Select::make('customer_request_id')->label('Solicitação do cliente')->options(fn () => Receipts::requestOptions(true))
                    ->visible(fn (Get $get) => $chooseRequest && $get('origin') === 'request')->searchable()->required()->rule('integer')->live()
                    ->afterStateUpdated(fn (Set $set) => $set('asset_ids', [])),
                Select::make('work_order_id')->label('Ordem de serviço')->options(fn () => Receipts::orderOptions(true))
                    ->visible(fn (Get $get) => ! $fixedSource && (! $chooseRequest || $get('origin') === 'order'))->searchable()->required()->rule('integer')->live()
                    ->afterStateUpdated(fn (Set $set) => $set('asset_ids', [])),
                Select::make('asset_ids')->tap(CatalogFields::searchable(...))->tap(Progressive::after(['customer_request_id', 'work_order_id'], enabled: ! $fixedSource))->label('Equipamentos recebidos')
                    ->placeholder('Buscar por código, nome, TAG ou série')
                    ->belowLabel('Selecione cada equipamento entregue. A observação e o anexo valem para todos os selecionados.')
                    ->multiple()->required()->maxItems(100)->live()
                    ->hint(function (Get $get): string {
                        $count = count((array) $get('asset_ids'));

                        return $count === 1 ? '1 selecionado' : $count.' selecionados';
                    })
                    ->disabled(fn (Get $get) => ! $context($get))
                    ->options(function (Get $get) use ($context) {
                        $source = $context($get);

                        return $source ? Asset::query()->where('customer_id', $source->customer_id)->orderBy('internal_code')
                            ->get(['id', 'internal_code', 'name', 'tag', 'serial_number'])
                            ->mapWithKeys(fn (Asset $asset) => [$asset->id => implode(' · ', array_filter($asset->only('internal_code', 'name', 'tag', 'serial_number'), fn ($value) => filled($value)))]) : [];
                    })
                    ->belowContent(function (Get $get) use ($context) {
                        $source = $context($get);
                        if (! $source) {
                            return [];
                        }
                        $registration = $source instanceof CustomerRequest ? new CustodyRegistration(null, $source->id) : new CustodyRegistration($source->id);

                        return (new RegistrationActions($registration))->asset(customerPath: fn () => $source->customer_id);
                    }),
                ...Receipts::eventFields(AssetCustodyEventType::Received),
            ])->action(function (Action $action, array $data) use ($fixedSource, $chooseRequest) {
                $source = $fixedSource ?? ($chooseRequest && ($data['origin'] ?? null) === 'request'
                    ? CustomerRequest::query()->findOrFail($data['customer_request_id'])
                    : WorkOrder::query()->findOrFail($data['work_order_id']));
                unset($data['customer_request_id'], $data['work_order_id'], $data['origin']);
                Receipts::saveEvent($action, $source, AssetCustodyEventType::Received, $data);
            });
    }
}
