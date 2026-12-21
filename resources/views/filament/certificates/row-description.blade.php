<div class="space-y-1 text-xs">
    <p>{{ $revision?->service_snapshot['work_order_number'] }} · Revisão {{ str_pad((string) $revision?->revision_no, 2, '0', STR_PAD_LEFT) }}</p>
    <div class="space-y-1 md:hidden">
        <p>{{ $revision?->customer_snapshot['legal_name'] }}</p>
        <p>{{ implode(' · ', array_filter([$revision?->asset_snapshot['internal_code'] ?? null, $revision?->asset_snapshot['tag'] ?? null, $revision?->asset_snapshot['name'] ?? null])) }}</p>
    </div>
</div>
