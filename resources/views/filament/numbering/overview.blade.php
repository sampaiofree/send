@use(App\Enums\IssuanceScope)
@use(App\Services\Numbering\NumberingDefaults)

<x-filament-panels::page>
    @php($configured = $this->overview())

    <x-filament::section icon="heroicon-o-hashtag" compact>
        <x-slot name="heading">Sequência de numeração</x-slot>
        <x-slot name="description">Os formatos padrão estão prontos para uso. Edite apenas se precisar.</x-slot>

        <div class="divide-y divide-gray-200 dark:divide-gray-700">
            @foreach (NumberingDefaults::TYPES as $type => $label)
                <div wire:key="numbering-{{ $type }}" class="grid grid-cols-[1fr_auto] items-center gap-3 py-5 first:pt-0 last:pb-0 md:grid-cols-[1fr_2fr_auto]">
                    <h3 class="text-sm font-semibold text-gray-950 dark:text-white">{{ $label }}</h3>
                    <div class="col-span-2 row-start-2 grid min-w-0 gap-3 text-sm md:col-span-1 md:row-start-auto sm:grid-cols-2">
                        @forelse ($configured->get($type, []) as $sequence)
                            <div class="min-w-0 space-y-1">
                                @if ($sequence->issuance_scope !== IssuanceScope::Shared)
                                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $sequence->issuance_scope === IssuanceScope::Accredited ? 'Acreditados' : 'Não acreditados' }}</p>
                                @endif
                                <p class="font-semibold text-primary-700 wrap-anywhere tabular-nums dark:text-primary-300">{{ $this->previewNumber($sequence) }}</p>
                                @if ($sequence->active)
                                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $sequence->reset_annually ? 'A numeração reinicia a cada ano' : 'Numeração contínua' }}</p>
                                @else
                                    <x-filament::badge color="warning">Inativa</x-filament::badge>
                                @endif
                            </div>
                        @empty
                            <p class="text-gray-500 dark:text-gray-400">A numeração anterior precisa de conferência.</p>
                        @endforelse
                    </div>
                    @if ($configured[$type]->isNotEmpty())
                        <div class="flex items-center gap-2">
                            {{ ($this->configureAction)(['type' => $type]) }}
                            @php($adjustable = $configured[$type]->filter(fn ($sequence) => $sequence->exists && $sequence->active))
                            @if ($adjustable->isNotEmpty())
                                <x-filament::dropdown :width="$adjustable->count() > 1 ? 'xs' : null" placement="bottom-end" wire:key="counters-{{ $type }}">
                                    <x-slot name="trigger">
                                        <x-filament::icon-button icon="heroicon-m-ellipsis-vertical" color="gray" label="Ações de {{ $label }}" />
                                    </x-slot>
                                    <x-filament::dropdown.list>
                                        @foreach ($adjustable as $sequence)
                                            {{ ($this->adjustCounterAction)(['type' => $type, 'scope' => $sequence->issuance_scope->value]) }}
                                        @endforeach
                                    </x-filament::dropdown.list>
                                </x-filament::dropdown>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-panels::page>
