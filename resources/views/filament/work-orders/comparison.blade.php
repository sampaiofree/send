<x-filament::section heading="Planejado × executado" icon="heroicon-o-arrows-right-left" description="Quantidades por item da revisão liberada. Serviços correspondentes concluídos reduzem o saldo. Diferenças aguardam avaliação.">
    <div class="divide-y divide-gray-200 dark:divide-white/10">
        @foreach($plannedLines as $line)
            @php
                $progress = $lineProgress[$line->id];
                $asset = $line->planning_snapshot['asset'];
                $type = $line->planning_snapshot['type'];
                $complete = bccomp($progress['outstanding'], '0', 3) === 0;
                $excess = bccomp($progress['excess'], '0', 3) > 0;
            @endphp
            <article class="py-5 first:pt-0 last:pb-0" wire:key="comparison-line-{{ $line->id }}">
                <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)] lg:items-start">
                    <div class="min-w-0">
                        <p class="text-xs text-gray-500 dark:text-gray-400">Item {{ $line->line_no }}</p>
                        <h3 class="mt-1 font-semibold text-gray-950 dark:text-white wrap-anywhere">{{ $line->planning_snapshot['service']['name'] }}</h3>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400 wrap-anywhere">
                            @if($asset)
                                {{ implode(' · ', array_filter([$asset['internal_code'], $asset['tag'] ?? null, $asset['name'] ?? null])) }}
                            @elseif($type)
                                {{ $type['name'] }} · Previsão por quantidade
                            @else
                                {{ $line->planning_snapshot['service']['billing_unit'] ?? 'Serviço por quantidade' }}
                            @endif
                        </p>
                        <div class="mt-2">
                            <x-filament::badge :color="$excess ? 'warning' : ($complete ? 'success' : 'info')">
                                {{ $excess ? 'Acima do previsto' : ($complete ? 'Atendido' : 'Saldo em aberto') }}
                            </x-filament::badge>
                        </div>
                    </div>
                    <dl class="grid grid-cols-1 gap-3 rounded-lg bg-gray-50 p-3 dark:bg-white/5 sm:grid-cols-4 sm:gap-4">
                        @foreach(['Previsto' => $progress['planned'], ($progress['identified'] !== null ? 'Identificados' : 'Vinculado') => $progress['identified'] ?? $progress['allocated'], 'Executado' => $progress['executed'], 'Saldo a executar' => $progress['outstanding']] as $label => $value)
                            <div class="min-w-0">
                                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                                <dd class="mt-1 text-xl font-semibold tabular-nums wrap-anywhere {{ $label === 'Executado' ? 'text-success-600 dark:text-success-400' : 'text-gray-950 dark:text-white' }}">{{ $quantity($value) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
                <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                    @if($progress['identified'] !== null)<span>Vinculados ao atendimento <strong class="font-medium">{{ $quantity($progress['allocated']) }}</strong></span>@endif
                    <span>Disponível para vincular <strong class="font-medium">{{ $quantity($progress['available']) }}</strong></span>
                    @if($excess)<span class="font-medium text-warning-700 dark:text-warning-400">Excedente {{ $quantity($progress['excess']) }}</span>@endif
                    <span>Ocorrências <strong class="font-medium">{{ $progress['occurrences'] }}</strong></span>
                    @if($progress['repetitions'])<span>Repetições <strong class="font-medium">{{ $progress['repetitions'] }}</strong></span>@endif
                    @if($progress['not_performed'])<span>Não realizadas ou interrompidas <strong class="font-medium">{{ $progress['not_performed'] }}</strong></span>@endif
                </div>
            </article>
        @endforeach
    </div>
    {{ $plannedLines->links() }}
</x-filament::section>

<x-filament::section heading="Divergências registradas" icon="heroicon-o-exclamation-triangle" description="Avalie o impacto, a autorização e as revisões necessárias para cada diferença.">
    <div class="divide-y divide-gray-200 dark:divide-white/10">
        @forelse($discrepancies as $difference)
            @php
                $item = $difference->executionItem;
                $previous = $difference->plannedItem?->planning_snapshot;
            @endphp
            <article class="space-y-3 py-4 first:pt-0 last:pb-0" wire:key="difference-{{ $difference->id }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="font-semibold text-gray-950 dark:text-white">{{ $difference->label() }}</h3>
                        <x-filament::badge :color="$difference->status === 'resolved' ? 'success' : 'warning'">{{ $difference->statusLabel() }}</x-filament::badge>
                        <x-filament::badge :color="$difference->blocking_status === 'non_blocking' ? 'success' : 'warning'">{{ $difference->blockingLabel() }}</x-filament::badge>
                    </div>
                </div>
                <div class="grid gap-3 text-sm sm:grid-cols-2">
                    <div class="min-w-0 rounded-lg bg-gray-50 p-3 dark:bg-white/5">
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Previsto</p>
                        @if($previous)
                            <p class="mt-1 font-medium wrap-anywhere">Item {{ $difference->plannedItem->line_no }} · {{ $previous['service']['name'] }}</p>
                            <p class="text-gray-500 dark:text-gray-400 wrap-anywhere">{{ $previous['asset']['tag'] ?? $previous['asset']['internal_code'] ?? $previous['type']['name'] ?? 'Serviço por quantidade' }}</p>
                            @if($difference->expected_quantity !== null)<p class="mt-1">Quantidade prevista: {{ $quantity($difference->expected_quantity) }}</p>@endif
                        @else
                            <p class="mt-1 text-gray-600 dark:text-gray-300">Sem item previsto vinculado</p>
                        @endif
                    </div>
                    <div class="min-w-0 rounded-lg bg-gray-50 p-3 dark:bg-white/5">
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Registrado</p>
                        <p class="mt-1 font-medium wrap-anywhere">{{ $item?->service_snapshot['name'] ?? '—' }}</p>
                        <p class="text-gray-500 dark:text-gray-400 wrap-anywhere">{{ $item?->asset_snapshot['tag'] ?? $item?->asset_snapshot['internal_code'] ?? 'Sem equipamento identificado' }} · {{ $item?->status->getLabel() ?? '—' }}</p>
                        @if($difference->actual_quantity !== null)<p class="mt-1">{{ $difference->kind === 'quantity_change' && $difference->expected_quantity !== null ? 'Quantidade vinculada na detecção' : 'Quantidade registrada' }}: {{ $quantity($difference->actual_quantity) }}</p>@endif
                    </div>
                </div>
                <p class="text-sm whitespace-pre-line wrap-anywhere"><span class="font-medium">Motivo:</span> {{ $difference->description }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $difference->detected_at->setTimezone($timezone)->format('d/m/Y H:i') }} · {{ $difference->detectedBy?->user->name ?? 'Sistema' }}</p>
                @if($event = $difference->latestEvent)
                    <div class="rounded-lg border border-gray-200 dark:border-white/10 p-3 text-sm space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-medium">{{ $event->label() }}</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $event->created_at->setTimezone($timezone)->format('d/m/Y H:i') }} · {{ $event->actor->user->name }}</p>
                        </div>
                        <dl class="grid gap-2 grid-cols-2 sm:grid-cols-4">
                            <div><dt class="text-xs text-gray-500 dark:text-gray-400">Impacto</dt><dd>{{ \App\Models\ExecutionDiscrepancy::impactOptions()[$event->impact] }}</dd></div>
                            <div><dt class="text-xs text-gray-500 dark:text-gray-400">Novo aceite comercial</dt><dd>{{ $event->requires_commercial_acceptance ? 'Necessário' : 'Dispensado' }}</dd></div>
                            <div><dt class="text-xs text-gray-500 dark:text-gray-400">Revisão da OS</dt><dd>{{ $event->requires_revision ? 'Necessária' : 'Dispensada' }}</dd></div>
                            <div><dt class="text-xs text-gray-500 dark:text-gray-400">Alcance</dt><dd>{{ $event->scope === 'whole_order' ? 'Toda a OS' : $difference->affected_items_count.' execução(ões)' }}</dd></div>
                        </dl>
                        <p class="whitespace-pre-line wrap-anywhere">{{ $event->reason }}</p>
                    </div>
                @endif
                @foreach($difference->revisionLinks as $link)
                    <x-filament::link :href="\App\Filament\Resources\WorkOrderResource::getUrl('revision', ['record' => $this->record, 'revision' => $link->revision->id, 'tab' => 'comparison'])" icon="heroicon-o-document-magnifying-glass">Revisão {{ $link->revision->displayNumber() }} · {{ $link->revision->state()->getLabel() }}</x-filament::link>
                @endforeach
                <div class="flex flex-wrap justify-end items-center gap-3">
                    @if($item)
                        @can('view', $item)
                            <x-filament::link :href="\App\Filament\Resources\WorkOrderResource::getUrl('execution-item', ['record' => $this->record, 'item' => $item->id])" icon="heroicon-o-arrow-top-right-on-square">Abrir execução</x-filament::link>
                        @endcan
                    @endif
                    @if($difference->latestEvent)
                        <x-filament::button size="sm" color="gray" wire:click="mountAction('discrepancyHistory', { difference: {{ $difference->id }} })">Histórico</x-filament::button>
                    @endif
                    @can('reconcile', $this->record)
                        <x-filament::button size="sm" wire:click="mountAction('reconcileDiscrepancy', { difference: {{ $difference->id }}, event: {{ $difference->latestEvent?->id ?? 0 }} })">{{ $difference->status === 'resolved' ? 'Reabrir avaliação' : 'Avaliar divergência' }}</x-filament::button>
                        @if($difference->status === 'in_review' && $difference->latestEvent?->requires_revision && auth()->user()->can('revise', $this->record))
                            @if($draftRevision)
                                @unless($difference->revisionLinks->contains('work_order_revision_id', $draftRevision->id))
                                    <x-filament::button tag="a" size="sm" color="gray" :href="\App\Filament\Resources\WorkOrderResource::getUrl('revision', ['record' => $this->record, 'revision' => $draftRevision->id, 'difference' => $difference->id])">Vincular à revisão</x-filament::button>
                                @endunless
                            @else
                                <x-filament::button size="sm" color="gray" wire:click="mountAction('createRevision', { difference: {{ $difference->id }} })">Criar revisão</x-filament::button>
                            @endif
                        @endif
                    @endcan
                </div>
            </article>
        @empty
            <div class="flex items-center gap-3 py-2 text-sm text-gray-500 dark:text-gray-400">
                <x-filament::icon icon="heroicon-o-check-circle" class="size-5 shrink-0 text-success-500 dark:text-success-300"/> Nenhuma divergência registrada nos itens da OS.
            </div>
        @endforelse
    </div>
    {{ $discrepancies->links() }}
</x-filament::section>
