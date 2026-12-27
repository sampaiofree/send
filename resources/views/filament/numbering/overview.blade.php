@use(App\Enums\IssuanceScope)

<x-filament-panels::page>
    @include('filament.components.settings-callout', ['key' => 'numbering'])
    @php($setup = app(\App\Services\Company\CompanyReadiness::class)->required())
    @php($configured = $this->overview())
    @php($case = $this->casePreview($configured))

    <x-filament::section icon="heroicon-o-hashtag" compact>
        <x-slot name="heading">Sequência de numeração</x-slot>
        <x-slot name="description">As prévias mostram os próximos números sem reservá-los.</x-slot>

        <div class="grid grid-cols-[1fr_auto] gap-x-3 divide-y divide-gray-200 md:grid-cols-[1fr_2fr_auto] dark:divide-gray-700">
            @if ($case)
                <div wire:key="numbering-case" class="col-span-full grid grid-cols-subgrid items-center gap-3 pb-5">
                    <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Atendimentos</h3>
                    <div class="col-span-2 row-start-2 min-w-0 space-y-1 text-sm md:col-span-1 md:row-start-auto">
                        @if ($case['pending'])
                            <p class="font-semibold">Aguardando confirmação</p>
                        @else
                            <p class="font-semibold text-primary-700 wrap-anywhere tabular-nums dark:text-primary-300">{{ $case['number'] }}</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $case['annual'] ? 'A numeração reinicia a cada ano' : 'Numeração contínua' }}</p>
                        @endif
                        <p class="text-gray-600 dark:text-gray-300">O atendimento recebe o número ao ser salvo pela primeira vez. A proposta herda esse número na emissão e a OS, na liberação.</p>
                        @foreach ($case['blocked'] as $label)
                            <p class="text-sm text-warning-700 dark:text-warning-400">{{ $label }} · A numeração anterior precisa de conferência.</p>
                        @endforeach
                    </div>
                    <div class="flex items-center">
                        {{ $this->configureCasesAction }}
                    </div>
                </div>
            @endif
            @foreach ($this->configurableTypes() as $type => $label)
                <div wire:key="numbering-{{ $type }}" class="col-span-full grid grid-cols-subgrid items-center gap-3 py-5 first:pt-0 last:pb-0">
                    <h3 class="text-sm font-semibold text-gray-950 dark:text-white">{{ $label }}</h3>
                    <div class="col-span-2 row-start-2 grid min-w-0 gap-3 text-sm md:col-span-1 md:row-start-auto sm:grid-cols-2">
                        @forelse ($configured->get($type, []) as $sequence)
                            @if ($setup && ! $sequence->exists)
                                <p class="text-gray-500 dark:text-gray-400">Não configurada</p>
                                @continue
                            @endif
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
                            {{ ($this->configureAction)(['type' => $type])->label($setup && ! $configured[$type]->first()->exists ? 'Configurar' : 'Editar') }}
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
