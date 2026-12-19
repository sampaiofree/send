<div class="space-y-1 text-xs md:hidden">
    <div>{{ $event->customer->legal_name }}</div>
    <a class="font-medium text-primary-600 hover:underline" href="{{ \App\Filament\Resources\WorkOrderResource::getUrl('view', ['record' => $event->work_order_id]) }}">{{ $event->workOrder->number?->display_number ?? 'Rascunho #'.$event->work_order_id }}</a>
    <div>{{ $event->occurred_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</div>
</div>
