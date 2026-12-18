@use(App\Enums\IssuanceScope)
@use(App\Filament\Resources\DocumentSequenceResource)

<x-filament::section>
    <x-slot name="heading">Sequência de numeração</x-slot>
    <x-slot name="description">Os formatos padrão estão prontos para uso. Edite apenas se precisar.</x-slot>

    <div class="divide-y divide-gray-200 dark:divide-gray-700">
        @foreach ($types as $type => $label)
            <div wire:key="numbering-{{ $type }}" class="grid grid-cols-[1fr_auto] items-center gap-3 py-5 first:pt-0 last:pb-0 md:grid-cols-[1fr_2fr_auto]">
                <h3 class="text-sm font-semibold text-gray-950 dark:text-white">{{ $label }}</h3>
                <div class="col-span-2 row-start-2 grid min-w-0 gap-3 text-sm md:col-span-1 md:row-start-auto sm:grid-cols-2">
                    @forelse ($configured->get($type, []) as $sequence)
                        <div class="min-w-0 space-y-1">
                            @if ($sequence->issuance_scope !== IssuanceScope::Shared)
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $sequence->issuance_scope === IssuanceScope::Accredited ? 'Acreditados' : 'Não acreditados' }}</p>
                            @endif
                            <p class="font-medium break-all tabular-nums">{{ DocumentSequenceResource::previewNumber($sequence) }}</p>
                            @if ($sequence->active)
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $sequence->reset_annually ? 'Reinício anual' : 'Contínua' }}</p>
                            @else
                                <x-filament::badge color="warning">Inativa</x-filament::badge>
                            @endif
                        </div>
                    @empty
                        <p class="text-gray-500 dark:text-gray-400">Escolha uma sequência existente ou crie outra.</p>
                    @endforelse
                </div>
                {{ ($this->configureAction)(['type' => $type]) }}
            </div>
        @endforeach
    </div>
</x-filament::section>

{{-- Render page actions outside the collapsible table that would otherwise host them. --}}
<x-filament-actions::modals />
