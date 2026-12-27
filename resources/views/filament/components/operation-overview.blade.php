@if ($indicators === [])
    <x-filament::section>
        <p class="text-sm text-gray-600 dark:text-gray-300">Nenhuma atividade operacional disponível para o seu perfil. Utilize os módulos autorizados no menu.</p>
    </x-filament::section>
@else
    <section class="operation-overview" aria-labelledby="send-summary">
        <h2 id="send-summary" class="mb-3 text-lg font-semibold tracking-tight">Resumo da operação</h2>
        <ol>
            @foreach ($indicators as $card)
                @php($group = $card['group'] ?? null)
                @php($tag = $card['url'] ? 'a' : 'div')
                <li>
                    <{{ $tag }} class="operation-card" data-color="{{ $card['color'] ?? 'primary' }}"
                        @if ($card['url'])
                            href="{{ $card['url'] }}" aria-label="{{ $group ? $group.' · ' : '' }}{{ $card['label'] }} ({{ $card['count'] }})"
                        @endif
                    >
                        <span class="operation-marker" aria-hidden="true">
                            <x-filament::icon :icon="$card['icon']" class="size-5" />
                        </span>
                        <span class="min-w-0">
                            @if ($group)
                                <span class="operation-group">{{ $group }}</span>
                            @endif
                            <span class="operation-label">{{ $card['label'] }}</span>
                        </span>
                        <strong>{{ $card['count'] }}</strong>
                    </{{ $tag }}>
                    @isset($card['metrics'])
                        <dl class="operation-metrics">
                            @if ($longest = $card['metrics']['longest'])
                                <div>
                                    <dt>
                                        <span class="mx-0.5 size-2.5 rounded-full bg-orange-500 dark:bg-orange-400" aria-hidden="true"></span>
                                        <span class="metric-label">Maior espera</span>
                                        <span class="metric-label-short" aria-hidden="true" title="Maior espera">Máx.</span>
                                    </dt>
                                    <dd class="operation-longest">
                                        @include('filament.components.operation-duration', ['duration' => $longest])
                                    </dd>
                                </div>
                            @endif
                            <div>
                                <dt>
                                    <x-filament::icon icon="heroicon-o-clock" class="size-3.5" aria-hidden="true" />
                                    <span class="metric-label">Tempo médio</span>
                                    <span class="metric-label-short" aria-hidden="true" title="Tempo médio">Média</span>
                                </dt>
                                <dd>
                                    @include('filament.components.operation-duration', ['duration' => $card['metrics']['average']])
                                </dd>
                            </div>
                        </dl>
                    @endisset
                    @unless ($loop->last)
                        <span class="operation-arrow" aria-hidden="true">
                            @if ($indicators[$loop->iteration]['cancelled'] ?? false)
                                <span class="w-4 border-t-2 border-dotted"></span>
                            @else
                                <x-filament::icon icon="heroicon-m-arrow-right" class="size-5" />
                            @endif
                        </span>
                    @endunless
                </li>
            @endforeach
        </ol>
    </section>
@endif
