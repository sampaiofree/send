<div class="space-y-1 text-xs">
    <p>{{ $record->workingRevision?->service_snapshot['work_order_number'] }}</p>
    <div class="space-y-1 md:hidden">
        <p>{{ $record->workingRevision?->customer_snapshot['legal_name'] }}</p>
        <p>{{ implode(' · ', array_filter([$record->workingRevision?->asset_snapshot['tag'] ?? null, $record->workingRevision?->asset_snapshot['name'] ?? $record->workingRevision?->asset_snapshot['internal_code'] ?? null])) }}</p>
    </div>
</div>
