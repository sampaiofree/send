<div class="space-y-1 text-sm font-normal whitespace-normal">
    <div class="md:hidden">
        <div>{{ $record->execution->workOrder->customer->legal_name }}</div>
        <div>{{ $record->execution->workOrder->number->display_number }}</div>
    </div>
    <div class="lg:hidden">{{ $equipment }}</div>
    <div class="md:hidden">
        <x-filament::badge :color="$state['color']">{{ $state['label'] }}</x-filament::badge>
    </div>
    @if($returnReason)
        <div class="line-clamp-2 wrap-anywhere text-danger-700 dark:text-danger-400">{{ $returnReason }}</div>
    @endif
    @if($reason)
        <div class="text-warning-700 dark:text-warning-400">{{ $reason }}</div>
    @endif
</div>
