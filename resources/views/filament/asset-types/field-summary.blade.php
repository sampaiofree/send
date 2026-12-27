<span class="send-field-summary">
    <span class="min-w-0">
        <strong class="block font-semibold">{{ $name }}</strong>
        <span class="send-field-meta">
            {{ $type?->getLabel() }}
            @if(filled($unit))
                <span class="send-field-unit">{{ $unit }}</span>
            @endif
        </span>
    </span>
    @if($required)
        <x-filament::badge color="info" size="sm" class="send-field-required">{{ $required }}</x-filament::badge>
    @endif
</span>
