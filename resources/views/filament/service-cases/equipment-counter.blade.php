<div class="grid justify-items-start gap-1 sm:justify-items-center">
    <x-filament::badge :color="($counter['optional'] ?? false) ? 'gray' : ($counter['complete'] ? 'success' : 'warning')">{{ $counter['label'] }}</x-filament::badge>
    @if(!$inSummary && !$editable && $counter['action'])
        <x-filament::link tag="button" size="sm" data-equipment-counter
            aria-label="{{ $counter['title'] }} do item {{ $number }} · {{ $counter['label'] }}"
            wire:click="mountAction('{{ $counter['action'] }}', {line: {{ $counter['line'] }}, document: '{{ $counter['document'] }}'})">
            {{ $counter['title'] }}
        </x-filament::link>
    @endif
</div>
