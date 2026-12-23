@php
    $color = match ($step['tone']) {
        'done' => 'success',
        'warning', 'danger' => $step['tone'],
        default => 'info',
    };
@endphp
<span class="flex flex-col items-start gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:gap-3">
    <span>{{ $title }}</span>
    <x-filament::badge :color="$color" class="fi-wrapped max-w-full tracking-normal">
        {{ $step['title'] }}
    </x-filament::badge>
</span>
