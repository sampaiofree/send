<div class="flex flex-wrap gap-x-3">
    @if(filled($event->asset_snapshot['tag'] ?? null))<span>TAG {{ $event->asset_snapshot['tag'] }}</span>@endif
    @if(filled($event->asset_snapshot['serial_number'] ?? null))<span>Série {{ $event->asset_snapshot['serial_number'] }}</span>@endif
</div>
<div class="space-y-1 text-xs md:hidden">
    @unless($inCase)
    <div>{{ $event->customer->legal_name }}</div>
    @if ($event->related_request_id && \App\Filament\Resources\AssetCustodyEventResource::canSeeRequests())
        <a class="block font-medium text-primary-600 hover:underline dark:text-primary-300" href="{{ \App\Filament\Resources\CustomerRequestResource::getUrl('view', ['record' => $event->related_request_id]) }}">Solicitação #{{ $event->related_request_id }}</a>
    @endif
    @if ($event->related_order_id)
    <a class="font-medium text-primary-600 hover:underline dark:text-primary-300" href="{{ \App\Filament\Resources\WorkOrderResource::getUrl('view', ['record' => $event->related_order_id]) }}">{{ $event->workOrder->number?->display_number ?? $event->workOrder->operational_status->getLabel().' #'.$event->related_order_id }}</a>
    @endif
    @endunless
    <div>{{ $event->occurred_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</div>
</div>
