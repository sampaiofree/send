@php
    use App\Filament\Resources\{ServiceCaseResource, WorkOrderResource};
    $link = fn ($tab) => ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => $tab]);
    $current = $flow['current'];
    $equipment = $flow['equipment'];
    $certificates = $flow['certificates'];
    $execution = $flow['execution'];
    $metrics = [];
    if ($execution) {
        $metrics[] = ['Serviços do plano executados', $execution['executed'], $execution['planned'], 'execucao'];
    }
    if ($equipment && $equipment['total']) {
        $metrics[] = ['Equipamentos recebidos', $equipment['received'], $equipment['total'], 'recebimento'];
    }
    if ($certificates) {
        $metrics[] = ['Certificados publicados', $certificates['published'], $certificates['total'], 'certificados'];
    }
    if ($equipment && $equipment['received']) {
        $metrics[] = ['Equipamentos devolvidos', $equipment['returned'], $equipment['received'], 'recebimento'];
    }
    $quantity = fn ($n) => rtrim(rtrim(number_format($n, 3, ',', '.'), '0'), ',');
    $icons = ['done' => 'heroicon-m-check', 'current' => 'heroicon-m-arrow-right', 'warning' => 'heroicon-m-exclamation-triangle', 'danger' => 'heroicon-m-x-mark', 'future' => 'heroicon-o-clock'];
    $labels = ['done' => 'Concluído', 'current' => 'Atual', 'warning' => 'Atenção', 'danger' => 'Interrompido', 'future' => 'Próxima etapa'];
@endphp
<div class="case-flow">
    <x-filament::section compact>
        <div class="flow-head">
            <div>
                <p class="flow-kicker">{{ $case->isOpen() ? 'Etapa atual' : 'Encerramento' }}
                    @if($case->isOpen() && $current['at'])
                        · {{ $current['at']->diffInSeconds(now()) < 60 ? 'agora' : $current['at']->copy()->locale('pt_BR')->diffForHumans() }}
                    @endif
                </p>
                <h2>{{ $current['title'] }}</h2>
                @if($current['detail'])<p class="flow-meta">{{ $current['detail'] }}</p>@endif
            </div>
            <div class="flex flex-wrap items-center gap-4">
                @if($case->isOpen())
                    <x-filament::link href="#etapa-atual" icon="heroicon-m-arrow-down">Localizar etapa</x-filament::link>
                @endif
                @if($flow['canComplete'])
                    {{ $this->completeCaseAction }}
                @elseif($current['tab'] === 'execucao' && ($execution['finished'] ?? false))
                    <x-filament::button tag="a" :href="WorkOrderResource::getUrl('view', ['record' => $order, 'tab' => 'closure'])">
                        Ver encerramento da OS
                    </x-filament::button>
                @elseif(isset($tabs[$current['tab']]))
                    <x-filament::button tag="a" :href="$link($current['tab'])" icon="heroicon-m-arrow-right" icon-position="after">
                        {{ 'Ver '.mb_strtolower($tabs[$current['tab']]) }}
                    </x-filament::button>
                @endif
            </div>
        </div>
        @if($metrics)
            <div class="flow-metrics">
                @foreach($metrics as [$label, $value, $total, $tab])
                    <a href="{{ $link($tab) }}">
                        <span>{{ $label }}</span>
                        <strong>{{ $quantity($value) }} <small>/ {{ $quantity($total) }}</small></strong>
                        <progress aria-label="{{ $label }}" max="{{ $total }}" value="{{ $value }}"></progress>
                    </a>
                @endforeach
            </div>
        @endif
    </x-filament::section>

    <x-filament::section compact heading="Fluxo do atendimento">
        <x-slot name="afterHeader">
            <x-filament::link :href="$link('historico')" icon="heroicon-o-clock">Histórico</x-filament::link>
        </x-slot>
        <ol class="flow-steps">
            @foreach($flow['steps'] as $step)
                <li class="flow-step" style="--flow-row: {{ intdiv($loop->index, 3) + 1 }}" data-tone="{{ $step['tone'] }}" @if(isset($step['current'])) aria-current="step" id="etapa-atual" tabindex="-1" @endif>
                    <div class="flow-marker">
                        <x-filament::icon :icon="$icons[$step['tone']]" class="size-4" />
                        <span class="sr-only">{{ $labels[$step['tone']] }}</span>
                    </div>
                    <div>
                        @if(isset($step['current']) && $case->isOpen())<span class="flow-kicker">Etapa atual</span>@endif
                        <h3>{{ $step['title'] }}</h3>
                        @if($step['detail'])<p>{{ $step['detail'] }}</p>@endif
                        @if($step['at'])<p>{{ $date($step['at']) }}</p>@endif
                        @if($step['actor'])<p>{{ $step['actor'] }}</p>@endif
                        @if($loop->first && $flow['earlier']->isNotEmpty())
                            <details>
                                <summary>{{ $flow['earlier']->count() }} etapas anteriores</summary>
                                <ol>
                                    @foreach($flow['earlier'] as $past)
                                        <li><strong>{{ $past['title'] }} {{ $past['detail'] }}</strong>
                                            <p>{{ $date($past['at']) }} {{ $past['actor'] }}</p>
                                        </li>
                                    @endforeach
                                </ol>
                            </details>
                        @endif
                    </div>
                    @unless($loop->last)
                        <span class="flow-arrow" aria-hidden="true"><x-filament::icon icon="heroicon-m-arrow-right" /></span>
                    @endunless
                </li>
            @endforeach
        </ol>
    </x-filament::section>

    @if($equipment || $certificates)
        <div class="flow-parallel">
            @if($equipment)
                <x-filament::section compact heading="Equipamentos" icon="heroicon-o-inbox-arrow-down">
                    <dl>
                        @if($equipment['expected'])<div><dt>Previstos em laboratório</dt><dd>{{ $equipment['expected'] }}</dd></div>@endif
                        <div><dt>Recebidos</dt><dd>{{ $equipment['received'] }}</dd></div>
                        <div><dt>Liberados para devolução</dt><dd>{{ $equipment['released'] }}</dd></div>
                        <div><dt>Devolvidos</dt><dd>{{ $equipment['returned'] }}</dd></div>
                    </dl>
                    @if($equipment['movements']->isNotEmpty())
                        <details>
                            <summary>Movimentações ({{ $equipment['movements']->count() }})</summary>
                            <ol>
                                @foreach($equipment['movements'] as $movement)
                                    <li><strong>{{ $movement['asset'] }} · {{ $movement['label'] }}</strong>
                                        <p class="flow-meta">{{ $date($movement['at']) }} · {{ $movement['actor'] }}</p>
                                    </li>
                                @endforeach
                            </ol>
                        </details>
                    @endif
                    <x-filament::link :href="$link('recebimento')">Ver recebimento e devoluções</x-filament::link>
                </x-filament::section>
            @endif
            @if($certificates)
                <x-filament::section compact heading="Certificados e laudos" icon="heroicon-o-document-check">
                    <dl>
                        <div><dt>Publicados</dt><dd>{{ $certificates['published'] }}</dd></div>
                        @foreach($certificates['states'] as $label => $count)
                            <div><dt>{{ $label }}</dt><dd>{{ $count }}</dd></div>
                        @endforeach
                    </dl>
                    @if($certificates['corrections'])<p>Publicações em revisão · {{ $certificates['corrections'] }}</p>@endif
                    <p class="flow-meta">Por serviço executado que exige documento.</p>
                    <x-filament::link :href="$link('certificados')">Ver certificados</x-filament::link>
                    <x-filament::link :href="$link('documentos')">Ver documentos</x-filament::link>
                </x-filament::section>
            @endif
        </div>
    @endif

    @if($flow['pending'])
        <x-filament::section compact heading="Pendências" icon="heroicon-o-exclamation-triangle" icon-color="warning">
            <ul class="flow-pending">
                @foreach($flow['pending'] as $area => $message)
                    @php($target = match ($area) { 'decisao' => 'proposta', 'divergencias' => 'execucao', default => $area })
                    <li>
                        <span>{{ $message }}</span>
                        <x-filament::link :href="$link($target)" icon="heroicon-m-arrow-right" icon-position="after">{{ $tabs[$target] }}</x-filament::link>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif
</div>
