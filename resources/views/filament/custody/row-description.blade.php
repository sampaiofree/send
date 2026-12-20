<div class="space-y-1 text-xs md:hidden">
    <div>{{ $event->customer->legal_name }}</div>
    @if ($event->related_request_id && \App\Filament\Resources\AssetCustodyEventResource::canSeeRequests())
        <a class="block font-medium text-primary-600 hover:underline" href="{{ \App\Filament\Resources\CustomerRequestResource::getUrl('view', ['record' => $event->related_request_id]) }}">Solicitação #{{ $event->related_request_id }}</a>
    @endif
    @if ($event->related_order_id)
    <a class="font-medium text-primary-600 hover:underline" href="{{ \App\Filament\Resources\WorkOrderResource::getUrl('view', ['record' => $event->related_order_id]) }}">{{ $event->workOrder->number?->display_number ?? 'Rascunho #'.$event->related_order_id }}</a>
    @endif
    <div>{{ $event->occurred_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</div>
</div>
