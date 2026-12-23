<div x-data="{ filter: '' }" class="space-y-4">
    @if($interventions->isNotEmpty())
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-2 text-sm text-gray-500 dark:text-gray-400">
                <x-filament::icon icon="heroicon-o-information-circle" class="mt-0.5 size-4 shrink-0"/>
                <span>{{ $interventions->contains('confirmed', true) ? 'Prazos por serviço e origem da confirmação.' : 'Previsões aguardam confirmação técnica.' }}</span>
            </div>
            @if($interventions->count() > 1)
                <div class="flex shrink-0 items-center gap-2">
                    <label for="intervention-date-filter" class="text-sm font-medium">Prazo</label>
                    <x-filament::input.wrapper class="w-full sm:w-44">
                        <x-filament::input.select id="intervention-date-filter" x-model="filter">
                            <option value="">Todos</option>
                            @foreach(\App\Services\Interventions\NextIntervention::DATE_STATES as $state => $label)
                                <option value="{{ $state }}">{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
            @endif
        </div>
        <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-white/10">
            <div class="hidden grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_7rem] items-center gap-4 bg-gray-50 px-4 py-3 text-xs font-medium text-gray-600 xl:grid dark:bg-white/5 dark:text-gray-400">
                <span>Serviço</span>
                <span>Última ocorrência</span>
                <span>Próxima intervenção</span>
                <span>Situação</span>
                <span class="sr-only">Ações</span>
            </div>
            <div class="divide-y divide-gray-200 dark:divide-white/10">
                @foreach($interventions as $intervention)
                    @php
                        $definition = $intervention['definition'];
                        $state = $intervention['date_state'];
                    @endphp
                    <div x-show="filter === '' || filter === @js($state)" class="grid grid-cols-2 items-center gap-x-4 gap-y-3 px-4 py-4 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_7rem]">
                        <div class="col-span-2 min-w-0 xl:col-span-1">
                            <h3 class="break-words text-sm font-semibold text-gray-950 dark:text-white">{{ $intervention['service'] }}</h3>
                            @if($state === 'unconfirmed')
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $intervention['status'] }}</p>
                            @endif
                        </div>
                        <div class="min-w-0">
                            <p class="mb-1 text-xs text-gray-500 xl:hidden dark:text-gray-400">Última ocorrência</p>
                            <p class="text-sm tabular-nums text-gray-700 dark:text-gray-200">{{ \Carbon\CarbonImmutable::parse($intervention['performed_on'])->format('d/m/Y') }}</p>
                        </div>
                        <div class="min-w-0">
                            <p class="mb-1 text-xs text-gray-500 xl:hidden dark:text-gray-400">Próxima intervenção</p>
                            <p class="text-base font-semibold tabular-nums text-gray-950 dark:text-white">{{ isset($definition['next_due_date']) ? \Carbon\CarbonImmutable::parse($definition['next_due_date'])->format('d/m/Y') : '—' }}</p>
                            @if($intervention['confirmed'])<p class="mt-0.5 text-xs text-success-600 dark:text-success-400">{{ $intervention['status'] }}</p>@endif
                        </div>
                        <div class="flex min-w-0">
                            <x-filament::badge :color="match($state) {'overdue' => 'danger', 'due_today', 'unconfirmed' => 'warning', 'upcoming' => 'info', default => 'gray'}">
                                {{ \App\Services\Interventions\NextIntervention::DATE_STATES[$state] }}
                            </x-filament::badge>
                        </div>
                        <div class="flex justify-end">
                            <x-filament::button size="sm" color="gray" icon="heroicon-o-clock" outlined
                                wire:click="mountAction('interventionHistory', { service_id: {{ $intervention['service_id'] }} })"
                                aria-label="Histórico de {{ $intervention['service'] }}">
                                Histórico
                            </x-filament::button>
                        </div>
                    </div>
                @endforeach
                <p x-cloak x-show="filter !== '' && ! @js($interventions->pluck('date_state')->all()).includes(filter)" class="px-4 py-6 text-center text-sm text-gray-500 dark:text-gray-400">Nenhum serviço com este prazo.</p>
            </div>
        </div>
    @else
        <p class="text-sm text-gray-500 dark:text-gray-400">Nenhuma intervenção registrada para este equipamento.</p>
    @endif
</div>
