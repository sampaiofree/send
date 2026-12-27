@if (empty($setup['steps']))
    <x-filament::callout id="company-setup" data-company-setup="pending" color="warning"
        icon="heroicon-o-exclamation-triangle" heading="Configuração inicial pendente"
        description="Peça ao administrador da empresa que conclua a configuração inicial para liberar novos atendimentos." />
@else
    @php($state = $setup['ready'] ? 'ready' : 'pending')
    <x-filament::section id="company-setup" wire:key="company-setup-{{ $state }}" data-company-setup="{{ $state }}"
        heading="Configuração inicial" icon="heroicon-o-clipboard-document-check" collapsible :collapsed="$setup['ready']"
        :description="$setup['ready'] ? 'Empresa pronta para novos atendimentos.' : 'A criação de atendimentos será liberada automaticamente quando os requisitos forem atendidos.'">
        <div class="space-y-4 text-sm">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <label for="company-setup-progress" class="font-medium">
                    Etapas concluídas{{ count($setup['steps']) < 5 ? ' no seu perfil' : '' }} · {{ $setup['completed'] }} de {{ count($setup['steps']) }}
                </label>
                <progress id="company-setup-progress" class="h-2 min-w-24 flex-1 overflow-hidden rounded-full"
                    value="{{ $setup['completed'] }}" max="{{ count($setup['steps']) }}"></progress>
            </div>
            <ul class="divide-y divide-gray-200 dark:divide-white/10">
                @foreach ($setup['steps'] as $key => $step)
                    @php($done = $setup['visible'][$key])
                    <li data-setup-step="{{ $key }}" data-ready="{{ match ($done) { true => 'true', false => 'false', null => 'waiting' } }}"
                        class="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-3 gap-y-1 py-3 sm:grid-cols-[auto_minmax(0,1fr)_auto]">
                        @if ($done === null)
                            <x-filament::icon icon="heroicon-o-clock" class="self-start text-gray-500 dark:text-gray-400" />
                        @else
                            <x-filament::icon :icon="$done ? 'heroicon-m-check-circle' : 'heroicon-o-exclamation-circle'"
                                :class="$done ? 'self-start text-success-600 dark:text-success-400' : 'self-start text-warning-700 dark:text-warning-400'" />
                        @endif
                        <div class="space-y-1">
                            <h3 class="font-medium">{{ $step['title'] }}<span class="sr-only"> · {{ match ($done) { true => 'Concluído', false => 'Pendente', null => 'Em espera' } }}</span></h3>
                            @if ($done === null)
                                <p class="text-gray-600 dark:text-gray-300">Aguardando a definição dos serviços.</p>
                            @elseif (! $done)
                                <p class="text-gray-600 dark:text-gray-300">{{ $step['description'] }}</p>
                            @elseif ($key === 'equipment')
                                <p class="text-gray-600 dark:text-gray-300">Nenhum tipo adicional é necessário no momento.</p>
                            @endif
                        </div>
                        @if ($done === false)
                            <div class="col-start-2 sm:col-start-3">
                                @if ($key === 'storage')
                                    {{ $this->checkStorageAction }}
                                @else
                                    <x-filament::link :href="$step['url']" :aria-label="'Configurar '.$step['title']"
                                        icon="heroicon-m-arrow-right" icon-position="after" class="min-h-11">Configurar</x-filament::link>
                                @endif
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($setup['otherPending'])
                <p class="text-gray-600 dark:text-gray-300">Peça ao administrador da empresa que conclua as etapas fora do seu perfil.</p>
            @endif
            @if ($setup['recommendations'])
                <div class="rounded-lg bg-gray-50 px-4 py-3 dark:bg-white/5">
                    <h3 class="font-medium">Recomendações opcionais</h3>
                    <div class="flex flex-wrap gap-x-5">
                        @foreach ($setup['recommendations'] as $label => $url)
                            <x-filament::link :href="$url" class="min-h-11">{{ $label }}</x-filament::link>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </x-filament::section>
@endif
