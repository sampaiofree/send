@php $asset = $equipment ?? $event->asset_snapshot; @endphp
<div class="flex flex-wrap gap-x-3">
    @if(filled($asset['tag'] ?? null))<span>TAG {{ $asset['tag'] }}</span>@endif
    @if(filled($asset['serial_number'] ?? null))<span>Série {{ $asset['serial_number'] }}</span>@endif
</div>
<div class="space-y-1 text-xs md:hidden">
    @if (!isset($equipment))
    <div>{{ $event->customer->legal_name }}</div>
    @if ($event->related_request_id && \App\Filament\Resources\AssetCustodyEventResource::canSeeRequests())
        <a class="block font-medium text-primary-600 hover:underline dark:text-primary-300" href="{{ \App\Filament\Resources\CustomerRequestResource::getUrl('view', ['record' => $event->related_request_id]) }}">Solicitação #{{ $event->related_request_id }}</a>
    @endif
    @if ($event->related_order_id)
    <a class="font-medium text-primary-600 hover:underline dark:text-primary-300" href="{{ \App\Filament\Resources\WorkOrderResource::getUrl('view', ['record' => $event->related_order_id]) }}">{{ $event->workOrder->number?->display_number ?? $event->workOrder->operational_status->getLabel().' #'.$event->related_order_id }}</a>
    @endif
    @endif
    @if($event)
    <div>{{ $event->occurred_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</div>
    @endif
</div>
@if(isset($equipment))
    <div class="md:hidden">@include('filament.service-cases.equipment-links')</div>
@endif
