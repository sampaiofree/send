<span class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
    <span>{{ $title }}</span>
    @if($label)
        <x-filament::badge :color="$color" class="fi-wrapped max-w-full tracking-normal">
            {{ $label }}
        </x-filament::badge>
    @endif
</span>
