<div class="space-y-0.5 text-xs text-gray-500">
    <div class="md:hidden font-medium">{{ $record->internal_code }}</div>
    @if (filled($record->tag) || filled($record->serial_number))
        <div class="md:hidden">{{ implode(' · ', array_filter([$record->tag, $record->serial_number], fn ($value) => filled($value))) }}</div>
    @endif
    <div class="md:hidden">{{ $record->customer->legal_name }}</div>
    <div class="lg:hidden">{{ $record->assetType->name }}</div>
    <div class="xl:hidden">{{ implode(' · ', array_filter([$record->location?->name, $record->locationSector?->catalog?->name, $record->location_detail])) }}</div>
</div>
