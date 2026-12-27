<div class="space-y-3 p-4">
    <h2 class="font-semibold">Certificados e laudos</h2>
    <div role="group" aria-label="Filtrar por situação" class="flex flex-wrap gap-2">
        @foreach($labels as $key => $label)
            @if($counts[$key] || in_array($key, ['all', 'pending', $active], true))
                <x-filament::button size="sm" :color="$active === $key ? 'primary' : 'gray'"
                    wire:click="$set('stage', '{{ $key }}')" aria-pressed="{{ $active === $key ? 'true' : 'false' }}">
                    {{ $label }} ({{ $counts[$key] }})
                </x-filament::button>
            @endif
        @endforeach
    </div>
</div>
