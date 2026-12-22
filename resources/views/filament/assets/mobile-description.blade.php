<div class="space-y-0.5 text-xs text-gray-500 dark:text-gray-400">
    <div class="md:hidden font-semibold text-primary-600 dark:text-primary-300">{{ $record->internal_code }}</div>
    @if (filled($record->tag) || filled($record->serial_number))
        <div class="md:hidden">@if(filled($record->tag)) TAG {{ $record->tag }} @endif
            @if(filled($record->serial_number)) Série {{ $record->serial_number }} @endif</div>
    @endif
    <div class="md:hidden">{{ $record->customer->legal_name }}</div>
    <div class="lg:hidden">{{ $record->assetType->name }}</div>
    <div class="xl:hidden">{{ implode(' · ', array_filter([$record->location?->name, $record->locationSector?->catalog?->name, $record->location_detail])) }}</div>
</div>
