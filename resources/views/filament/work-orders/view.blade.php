<x-filament-panels::page>
    @php
        $date = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->format('d/m/Y') : null;
        $pending = array_keys(array_filter(['responsável' => !$plan['coordinator'], 'escopo' => blank($plan['scope']), 'itens' => !$plan['items']]));
    @endphp
    @unless($draft)
        <div class="flex flex-wrap items-center gap-3">
            <x-filament::badge :color="$this->record->operational_status->getColor()">{{ $this->record->operational_status->getLabel() }}</x-filament::badge>
            <span class="text-sm text-gray-500">{{ $plan['customer']['legal_name'] }} · Revisão {{ str_pad((string) $plan['revision_no'], 2, '0', STR_PAD_LEFT) }}</span>
        </div>
        <x-filament::tabs label="Central da OS">
            @foreach (['summary' => 'Resumo', 'planning' => 'Planejamento', 'executions' => 'Execuções'] + ($canAudit ? ['history' => 'Histórico'] : []) as $key => $label)
                <x-filament::tabs.item :active="$tab === $key" wire:click="$set('tab', '{{ $key }}')">{{ $label }}</x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>
        <div wire:loading.delay wire:target="tab" class="text-sm text-gray-500">Carregando...</div>
        @if($tab === 'summary')
            <x-filament::section heading="Execuções por equipamento e serviço">
                <div class="grid gap-4 grid-cols-2 lg:grid-cols-4">
                    @foreach (['Execuções registradas' => $itemCounts->sum(), 'Pendentes' => $itemCounts->get('pending', 0), 'Em execução' => $itemCounts->get('in_progress', 0), 'Executados' => $itemCounts->get('performed', 0)] as $label => $count)
                        <div><div class="text-sm text-gray-500">{{ $label }}</div><div class="text-2xl font-semibold">{{ $count }}</div></div>
                    @endforeach
                </div>
                <x-filament::button color="gray" size="sm" class="mt-4" wire:click="$set('tab', 'executions')">Consultar execuções</x-filament::button>
            </x-filament::section>
            <x-filament::section heading="Quantidades planejadas">
                <div class="divide-y divide-gray-200">
                    @foreach($planned as $line)
                        <div class="py-2 flex flex-wrap justify-between gap-2 text-sm"><span>{{ $line['service'] }} · {{ $line['unit'] }}</span><strong>{{ str_replace('.', ',', rtrim(rtrim($line['quantity'], '0'), '.')) }}</strong></div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif
        @if($tab === 'executions')
            <x-filament::section heading="Itens planejados">
                <div class="divide-y divide-gray-200">
                    @foreach($plannedLines as $line)
                        <div class="py-3 flex flex-wrap justify-between gap-3 text-sm">
                            <div><strong>{{ $line->planning_snapshot['service']['name'] }}</strong><p class="text-gray-500">{{ implode(' · ', array_filter([$line->planning_snapshot['asset']['internal_code'] ?? $line->planning_snapshot['type']['name'] ?? 'Sem equipamento', $line->planning_snapshot['asset']['tag'] ?? null, $line->planning_snapshot['asset']['name'] ?? null])) }} · Previsto {{ str_replace('.', ',', rtrim(rtrim($line->quantity, '0'), '.')) }}</p></div>
                            <div class="flex flex-wrap items-center gap-2">
                                @if($line->asset_id && $line->latestExecutionItem)
                                    <x-filament::badge :color="$line->latestExecutionItem->status->getColor()">{{ $line->latestExecutionItem->status->getLabel() }}</x-filament::badge>
                                    <x-filament::button tag="a" size="sm" color="gray" :href="\App\Filament\Resources\WorkOrderResource::getUrl('execution-item', ['record' => $this->record, 'item' => $line->latestExecutionItem->id])">Abrir execução</x-filament::button>
                                @else
                                    @if($line->execution_items_count)
                                        <span class="text-gray-500">{{ $line->execution_items_count }} ocorrência(s)</span>
                                    @else
                                        <x-filament::badge color="gray">Pendente</x-filament::badge>
                                    @endif
                                    @can('recordExecution', $this->record)
                                        <x-filament::button tag="a" size="sm" color="gray" :href="\App\Filament\Resources\WorkOrderResource::getUrl('execution-item', ['record' => $this->record, 'planned' => $line->id])">Registrar execução</x-filament::button>
                                    @endcan
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
                {{ $plannedLines->links() }}
            </x-filament::section>
            <x-filament::section heading="Execuções registradas">
                @can('recordExecution', $this->record)
                    <x-filament::button tag="a" color="gray" size="sm" icon="heroicon-m-plus" :href="\App\Filament\Resources\WorkOrderResource::getUrl('execution-item', ['record' => $this->record])">Adicionar equipamento ou serviço</x-filament::button>
                @endcan
                <div class="divide-y divide-gray-200">
                    @forelse($executionItems as $item)
                        <div class="grid gap-3 py-4 sm:grid-cols-2 lg:grid-cols-4">
                            <div><a class="font-semibold text-primary-600 hover:underline" href="{{ \App\Filament\Resources\WorkOrderResource::getUrl('execution-item', ['record' => $this->record, 'item' => $item->id]) }}">{{ $item->service_snapshot['name'] }}</a><p class="text-sm text-gray-500">{{ $item->asset_snapshot ? implode(' · ', array_filter(\Illuminate\Support\Arr::only($item->asset_snapshot, ['internal_code', 'name', 'tag', 'serial_number']))) : 'Sem equipamento identificado' }}</p></div>
                            <div class="text-sm">{{ $item->responsible->user->name }}<p class="text-gray-500">{{ $item->execution->mode->getLabel() }} · {{ $item->location_snapshot['name'] }}</p></div>
                            <div class="text-sm"><span class="text-gray-500">Data real</span><p>{{ $item->performed_on?->format('d/m/Y') ?? '—' }}</p></div>
                            <div class="flex flex-wrap items-start content-start gap-2"><x-filament::badge :color="$item->status->getColor()">{{ $item->status->getLabel() }}</x-filament::badge>@if(!$item->planned_item_id)<x-filament::badge color="warning">Adicional</x-filament::badge>@endif @if($item->discrepancies_count)<x-filament::badge color="warning">Diferença pendente</x-filament::badge>@endif</div>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">Nenhum serviço individual registrado.</p>
                    @endforelse
                </div>
                {{ $executionItems->links() }}
            </x-filament::section>
            <x-filament::section heading="Atendimentos" collapsible collapsed>
                <div class="divide-y divide-gray-200">
                    @forelse ($visits as $visit)
                        <div class="grid gap-3 py-4 sm:grid-cols-2 lg:grid-cols-4 first:pt-0">
                            <div><a wire:navigate class="font-semibold text-primary-600 hover:underline" href="{{ \App\Filament\Resources\WorkOrderResource::getUrl('execution', ['record' => $this->record, 'visit' => $visit->id]) }}">{{ $visit->mode->getLabel() }} · {{ $visit->location_snapshot['name'] }}</a><p class="text-sm text-gray-500">{{ $visit->responsible->user->name }}</p></div>
                            <div class="text-sm"><span class="text-gray-500">Início real</span><p>{{ $visit->started_at?->setTimezone($timezone)->format('d/m/Y H:i') ?? '—' }}</p></div>
                            <div class="text-sm"><span class="text-gray-500">Término real</span><p>{{ $visit->ended_at?->setTimezone($timezone)->format('d/m/Y H:i') ?? '—' }}</p></div>
                            <div><x-filament::badge :color="$visit->status->getColor()">{{ $visit->status->getLabel() }}</x-filament::badge></div>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">Nenhum atendimento registrado.</p>
                    @endforelse
                </div>
                {{ $visits->links() }}
            </x-filament::section>
        @endif
        @if($tab === 'history')
            <x-filament::section heading="Histórico operacional">
                <div class="divide-y divide-gray-200">
                    @forelse($history as $event)
                        <div class="py-3 text-sm">
                            <p class="font-medium">{{ match($event->action) {
                                'work_order.opened' => 'OS liberada',
                                'work_order_revision.released' => 'Revisão liberada',
                                'service_execution.recorded' => 'Atendimento registrado',
                                'service_execution.status_changed' => 'Atendimento atualizado',
                                'service_execution_item.recorded' => 'Execução de serviço registrada',
                                'service_execution_item.updated' => 'Execução de serviço atualizada',
                                'work_order.execution_started' => 'Execução da OS iniciada',
                                'work_order.draft_created' => 'Rascunho criado',
                                'work_order.draft_updated' => 'Rascunho atualizado',
                                default => 'Registro operacional',
                            } }}</p>
                            <p class="text-gray-500">{{ $event->occurred_at->setTimezone($timezone)->format('d/m/Y H:i') }} · {{ $event->actor_name ?? 'Sistema' }}</p>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">Nenhum evento registrado.</p>
                    @endforelse
                </div>
                {{ $history->links() }}
            </x-filament::section>
        @endif
    @endunless
    @if($draft || in_array($tab, ['summary', 'planning'], true))
    <x-filament::section>
        <x-slot name="heading">Ordem de serviço direta · Revisão {{ str_pad((string) ($plan['revision_no'] ?? 0), 2, '0', STR_PAD_LEFT) }}</x-slot>
        <x-slot name="afterHeader">
            <x-filament::badge :color="$draft ? 'warning' : 'success'">{{ $draft ? 'Rascunho' : 'Liberada' }}</x-filament::badge>
        </x-slot>
        <x-slot name="description">
            @if($draft)
                O rascunho não autoriza a execução. {{ $pending ? 'Para liberar, complete o planejamento com '.implode(', ', $pending).'.' : 'Confira o planejamento antes de registrar a autorização.' }}
            @else
                Liberada por {{ $plan['released_by'] }} em {{ \Carbon\CarbonImmutable::parse($plan['released_at'])->setTimezone($plan['tenant']['timezone'])->format('d/m/Y H:i') }}. Revisão preservada para consulta.
            @endif
        </x-slot>
        <dl class="grid gap-5 text-sm sm:grid-cols-2 lg:grid-cols-3">
            @foreach (['Cliente' => $plan['customer']['legal_name'], 'Contato solicitante' => $plan['contact']['name'] ?? null, 'Endereço ou instalação' => $plan['location']['name'] ?? null, 'Responsável' => $plan['coordinator'], 'Início previsto' => $date($plan['expected_start_date']), 'Entrega prevista' => $date($plan['expected_delivery_date']), 'Pedido do cliente' => $plan['purchase_order_reference'], 'Justificativa da OS direta' => $plan['direct_reason'], 'Escopo do serviço' => $plan['scope'], 'Observações' => $plan['notes']] as $label => $value)
                @continue($label === 'Observações' && blank($value))
                <div class="min-w-0"><dt class="text-gray-500">{{ $label }}</dt><dd class="mt-1 font-medium whitespace-pre-line wrap-anywhere">{{ $value ?: '—' }}</dd></div>
            @endforeach
        </dl>
    </x-filament::section>
    @endif
    @if($draft || $tab === 'planning')
    <x-filament::section heading="Itens e serviços">
        <div class="divide-y divide-gray-200 text-sm">
            @forelse($plan['items'] as $item)
                <div class="grid gap-3 py-4 first:pt-0 last:pb-0 sm:grid-cols-2 lg:grid-cols-3">
                    <div class="wrap-anywhere"><strong>{{ $item['service']['name'] }}</strong>
                        <p class="mt-1 text-gray-500">{{ \App\Enums\ServiceExecutionMode::from($item['planned_mode'])->getLabel() }} · {{ $item['location']['name'] ?? 'Local a definir' }}</p>
                    </div>
                    <div class="wrap-anywhere">{{ str_replace('.', ',', rtrim(rtrim($item['quantity'], '0'), '.')) }} × {{ $item['type']['name'] ?? $item['service']['billing_unit'] }}
                        <p class="mt-1 text-gray-500">{{ $item['asset'] ? implode(' · ', array_filter([$item['asset']['internal_code'], $item['asset']['name'], $item['asset']['tag'], $item['asset']['serial_number']])) : ($item['type'] ? 'Quantidade por tipo' : 'Sem equipamento') }}</p>
                    </div>
                    <div class="whitespace-pre-line wrap-anywhere">{{ $item['description'] !== $item['service']['name'] ? $item['description'] : '' }} {{ $item['notes'] }}</div>
                </div>
            @empty
                <p class="text-gray-500">Nenhum item planejado.</p>
            @endforelse
        </div>
    </x-filament::section>
    @unless($draft)
        @php($approval = $plan['authorization'])
        <x-filament::section heading="Autorização operacional">
            <p class="text-sm wrap-anywhere">{{ $approval['authorized_by_name'] }} · {{ \App\Actions\WorkOrders\ReleaseWorkOrder::METHODS[$approval['method']] }} · {{ $approval['reference'] }}</p>
            <p class="mt-1 text-sm text-gray-500">Autorização em {{ \Carbon\CarbonImmutable::parse($approval['occurred_at'])->setTimezone($plan['tenant']['timezone'])->format('d/m/Y H:i') }} para o escopo desta revisão.</p>
        </x-filament::section>
    @endunless
    @endif
</x-filament-panels::page>
