@php
    use App\Filament\Resources\ServiceCaseResource;
    $link = fn ($tab) => $tab === 'recebimento' ? ServiceCaseResource::itemsUrl($case, 'recebimento') : ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => $tab]);
    $current = $flow['current'];
    $equipment = $flow['equipment'];
    $certificates = $flow['certificates'];
    $execution = $flow['execution'];
    $steps = $flow['steps'];
    $previewStart = $flow['previewStart'];
    $previousCount = $flow['earlier']->count();
    $metrics = [];
    if ($execution) {
        $metrics[] = ['Serviços do plano executados', $execution['executed'], $execution['planned'], 'execucao'];
    }
    if ($equipment && ($equipment['total'] || $equipment['received'])) {
        $metrics[] = ['Equipamentos recebidos', $equipment['received'], $equipment['total'], 'recebimento'];
    }
    if ($certificates) {
        $metrics[] = ['Certificados publicados', $certificates['published'], $certificates['total'], 'certificados'];
    }
    if ($equipment && $equipment['received']) {
        $metrics[] = ['Equipamentos devolvidos', $equipment['returned'], $equipment['received'], 'recebimento'];
    }
    $quantity = fn ($n) => rtrim(rtrim(number_format($n, 3, ',', '.'), '0'), ',');
    $icons = ['done' => 'heroicon-m-check', 'current' => 'heroicon-m-map-pin', 'warning' => 'heroicon-m-exclamation-triangle', 'danger' => 'heroicon-m-x-mark', 'future' => 'heroicon-o-clock'];
    $labels = ['done' => 'Concluído', 'current' => 'Atual', 'warning' => 'Atenção', 'danger' => 'Interrompido', 'future' => 'Próxima etapa'];
@endphp
<div class="case-flow" x-data="{ expanded: false }">
    @include('filament.service-cases.advance')

    @if($metrics || $flow['pending'])
        <div class="flow-overview">
            @if($metrics)
                <x-filament::section compact class="flow-progress" heading="Progresso do atendimento">
                    <div class="flow-metrics">
                        @foreach($metrics as [$label, $value, $total, $tab])
                            <a href="{{ $link($tab) }}">
                                <span>{{ $label }} <x-filament::icon icon="heroicon-m-arrow-right" class="size-4 shrink-0" aria-hidden="true" /></span>
                                <strong>{{ $quantity($value) }} @if($total !== null)<small>/ {{ $quantity($total) }}</small>@endif</strong>
                                @if($total !== null)<progress aria-label="{{ $label }}" max="{{ $total }}" value="{{ $value }}"></progress>@endif
                            </a>
                        @endforeach
                    </div>
                </x-filament::section>
            @endif

            @if($flow['pending'])
                <x-filament::section compact class="flow-tasks" heading="Pendências ({{ count($flow['pending']) }})" icon="heroicon-o-exclamation-triangle" icon-color="warning">
                    <ul class="flow-pending">
                        @foreach($flow['pending'] as $area => $message)
                            @php
                                $target = match ($area) { 'decisao' => 'proposta', 'divergencias' => 'execucao', default => $area };
                            @endphp
                            <li>
                                <span>{{ $message }}</span>
                                <x-filament::link :href="$link($target)" icon="heroicon-m-arrow-right" icon-position="after">{{ $tabs[$target] }}</x-filament::link>
                            </li>
                        @endforeach
                    </ul>
                </x-filament::section>
            @endif
        </div>
    @endif

    <x-filament::section compact class="flow-timeline" heading="Fluxo do atendimento"
        description="Etapas visíveis para o seu perfil">
        <x-slot name="afterHeader">
            <x-filament::button
                type="button" color="gray" size="sm" icon="heroicon-o-information-circle"
                aria-haspopup="dialog" aria-controls="case-flow-guide"
                x-on:click="$dispatch('open-modal', { id: 'case-flow-guide' })"
            >
                Entender o fluxo
            </x-filament::button>
        </x-slot>

        <ol class="flow-steps" id="case-flow-steps" x-ref="steps" tabindex="-1" x-bind:data-expanded="expanded.toString()">
            @foreach($steps as $step)
                @php
                    $row = intdiv($loop->index, 3);
                    $reverse = $row % 2 === 1;
                    $column = $reverse ? 3 - $loop->index % 3 : 1 + $loop->index % 3;
                    $arrow = $loop->iteration % 3 === 0 ? 'down' : ($reverse ? 'left' : 'right');
                    $number = $loop->iteration + ($loop->first ? 0 : $previousCount);
                @endphp
                <li class="flow-step" style="--flow-row: {{ $row + 1 }}; --flow-col: {{ $column }}"
                    data-tone="{{ $step['tone'] }}" data-arrow="{{ $arrow }}"
                    @if($loop->index < $previewStart || $loop->index >= $previewStart + 3) data-outside-preview @endif
                    @if($loop->index === $previewStart + 2) data-preview-last @endif
                    @if(isset($step['current'])) aria-current="step" id="etapa-atual" tabindex="-1" @endif>
                    <div class="flow-marker">
                        <x-filament::icon :icon="$icons[$step['tone']]" class="size-4" />
                        <span class="sr-only">{{ $labels[$step['tone']] }}</span>
                    </div>
                    <div class="min-w-0">
                        @if(isset($step['current']) && $case->allowsChanges())<span class="flow-kicker">Etapa atual</span>@endif
                        <h3>{{ $step['title'] }}</h3>
                        @if($step['detail'])<p class="text-sm">{{ $step['detail'] }}</p>@endif
                        @if($step['at'])<p>{{ $date($step['at']) }}</p>@endif
                        @if($step['actor'])<p>{{ $step['actor'] }}</p>@endif
                        @if($loop->first && $previousCount)
                            <details x-bind:open="expanded">
                                <summary>{{ $previousCount }} etapas anteriores</summary>
                                <ol>
                                    @foreach($flow['earlier'] as $past)
                                        <li><strong>{{ sprintf('%02d', $loop->iteration + 1) }} · {{ $past['title'] }} {{ $past['detail'] }}</strong>
                                            <p>{{ $date($past['at']) }} {{ $past['actor'] }}</p>
                                        </li>
                                    @endforeach
                                </ol>
                            </details>
                        @endif
                    </div>
                    <span class="flow-number" aria-hidden="true">{{ sprintf('%02d', $number) }}</span>
                    @unless($loop->last)
                        <span class="flow-arrow" aria-hidden="true"><x-filament::icon icon="heroicon-m-arrow-right" /></span>
                    @endunless
                </li>
            @endforeach
        </ol>
        @if($steps->count() > 3)
            <div class="flow-toggle">
                <x-filament::button type="button" color="gray" size="sm" aria-controls="case-flow-steps"
                    x-bind:aria-expanded="expanded.toString()"
                    x-on:click="expanded = !expanded; $nextTick(() => { $refs.steps.focus({ preventScroll: true }); $refs.steps.scrollIntoView({ block: 'start' }) })">
                    <span x-show="!expanded">Ver todas as etapas ({{ $steps->count() + $previousCount }})</span>
                    <span x-cloak x-show="expanded">Recolher etapas</span>
                    <x-filament::icon icon="heroicon-m-chevron-down" class="size-4" x-bind:class="{ 'rotate-180': expanded }" />
                </x-filament::button>
            </div>
        @endif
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
                    <x-filament::link :href="$link('recebimento')">Ver equipamentos</x-filament::link>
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
</div>

@include('filament.service-cases.flow-guide')
