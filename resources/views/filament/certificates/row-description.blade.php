<div class="space-y-1 text-xs">
    <p>{{ $revision?->service_snapshot['work_order_number'] }}</p>
    <div class="space-y-1 md:hidden">
        <p>{{ $revision?->customer_snapshot['legal_name'] }}</p>
        <p>{{ implode(' · ', array_filter([$revision?->asset_snapshot['tag'] ?? null, $revision?->asset_snapshot['name'] ?? $revision?->asset_snapshot['internal_code'] ?? null])) }}</p>
    </div>
</div>
