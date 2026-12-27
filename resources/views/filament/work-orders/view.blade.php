<x-filament-panels::page>
    @php
        $date = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->format('d/m/Y') : null;
        $quantity = fn ($value) => str_replace('.', ',', str_contains((string) $value, '.') ? rtrim(rtrim((string) $value, '0'), '.') : (string) $value);
        $cancelled = $this->record->operational_status === \App\Enums\WorkOrderStatus::Cancelled;
        $pending = array_keys(array_filter(['coordenador da OS' => !$plan['coordinator'], 'escopo' => blank($plan['scope']), 'itens' => !$plan['items']]));
    @endphp
    @if($this->record->source_proposal_id || $commercialBlocker)
        <x-filament::section>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="font-semibold">{{ $this->record->source_proposal_id ? 'Vínculo comercial' : 'Liberação comercial pendente' }}</p>
                    @if($this->record->source_proposal_id)
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $proposalNumber ?? 'Proposta em rascunho' }}{{ $applied ? ' · Revisão '.$applied['revision'] : '' }}</p>
                    @endif
                    @if($deliveryTerms = $applied['delivery_terms'] ?? null)
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Prazo informado na proposta: {{ $deliveryTerms }}</p>
                    @endif
                    @if($commercialBlocker)
                        <p class="mt-1 text-sm text-warning-700 dark:text-warning-300">{{ $commercialBlocker }}</p>
                    @elseif($this->needsCommercialApplication())
                        <p class="mt-1 text-sm text-warning-700 dark:text-warning-300">O aceite comercial vigente aguarda aplicação ao planejamento.</p>
                    @elseif($applied)
                        <p class="mt-1 text-sm text-success-600 dark:text-success-300">Aceite comercial registrado</p>
                    @endif
                </div>
                @if($proposalUrl)
                    <x-filament::link :href="$proposalUrl">Consultar proposta</x-filament::link>
                @endif
            </div>
        </x-filament::section>
    @endif
    @unless($draft)
        <div class="flex flex-wrap items-center gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 dark:border-white/10 dark:bg-gray-900">
            <x-filament::badge :color="$this->record->operational_status->getColor()">{{ $this->record->operational_status->getLabel() }}</x-filament::badge>
            <strong class="wrap-anywhere">{{ $plan['customer']['legal_name'] }}</strong>
            <span class="text-sm text-gray-600 dark:text-gray-300">Revisão vigente {{ str_pad((string) $plan['revision_no'], 2, '0', STR_PAD_LEFT) }}</span>
            @if($itemCounts->get('pending'))
                <span class="text-sm font-medium text-warning-700 dark:text-warning-300">Execuções pendentes · {{ $itemCounts->get('pending') }}</span>
            @endif
            @if($tab !== 'comparison')
                <x-filament::link tag="button" class="ms-auto" icon="heroicon-o-arrows-right-left" wire:click="$set('tab', 'comparison')">Comparar planejado e executado</x-filament::link>
            @endif
        </div>
        @php
            // Only signal differences available on the current authorized page.
            $differences = $discrepancies?->getCollection() ?? $executionItems?->getCollection()->flatMap->discrepancies ?? collect();
        @endphp
        @if($differences->contains(fn ($difference) => $difference->status !== 'resolved'))
            <div role="status" class="rounded-lg border border-warning-200 bg-warning-50 p-3 text-sm text-warning-900 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-200">
                Há divergências pendentes nesta página. Confira os impedimentos de cada item no comparativo.
            </div>
        @endif
        @if($draftRevision)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-warning-200 bg-warning-50 p-3 text-sm dark:border-warning-500/30 dark:bg-warning-500/10">
                <div><p class="font-medium">Revisão {{ $draftRevision->displayNumber() }} · {{ $draftRevision->state()->getLabel() }}</p><p class="text-gray-600 dark:text-gray-300">{{ $draftRevision->change_reason }}</p></div>
                <div class="flex flex-wrap gap-2">
                    @can('revise', $this->record)<x-filament::button tag="a" size="sm" :href="\App\Filament\Resources\WorkOrderResource::getUrl('revision', ['record' => $this->record, 'revision' => $draftRevision->id])">Continuar revisão</x-filament::button>@endcan
                    <x-filament::button tag="a" size="sm" color="gray" :href="\App\Filament\Resources\WorkOrderResource::getUrl('revision', ['record' => $this->record, 'revision' => $draftRevision->id, 'tab' => 'comparison'])">Comparar revisões</x-filament::button>
                </div>
            </div>
        @endif
        @php
            $mainTabs = $case ? ['executions' => 'Execuções'] : ['summary' => 'Resumo', 'planning' => 'Planejamento', 'executions' => 'Execuções'];
            $moreTabs = ['comparison' => 'Comparativo', 'revisions' => 'Revisões', 'closure' => 'Encerramento']
                + ($canAudit ? ['history' => 'Histórico'] : []);
        @endphp
        <div class="flex flex-wrap items-center justify-between gap-2">
            <x-filament::tabs label="Central da OS" class="max-w-full flex-wrap gap-y-1">
                @if($case)
                    <x-filament::tabs.item tag="a" :href="\App\Filament\Resources\ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'atendimento'])">Resumo do atendimento</x-filament::tabs.item>
                    <x-filament::tabs.item tag="a" :href="\App\Filament\Resources\ServiceCaseResource::orderUrl($case, 'informacoes')">Planejamento da OS</x-filament::tabs.item>
                @endif
                @foreach ($mainTabs as $key => $label)
                    <x-filament::tabs.item :active="$tab === $key" wire:click="$set('tab', '{{ $key }}')">{{ $label }}</x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>
            <x-filament::dropdown placement="bottom-end">
                <x-slot name="trigger">
                    <x-filament::button icon="heroicon-o-chevron-down" icon-position="after" :color="isset($moreTabs[$tab]) ? 'primary' : 'gray'">
                        {{ $moreTabs[$tab] ?? 'Mais opções' }}
                    </x-filament::button>
                </x-slot>
                <x-filament::dropdown.list>
                    @foreach ($moreTabs as $key => $label)
                        <x-filament::dropdown.list.item wire:click="$set('tab', '{{ $key }}')" :icon="$tab === $key ? 'heroicon-o-check' : null">
                            {{ $label }}
                        </x-filament::dropdown.list.item>
                    @endforeach
                </x-filament::dropdown.list>
            </x-filament::dropdown>
        </div>
        <div wire:loading.delay wire:target="tab" class="text-sm text-gray-500 dark:text-gray-400">Carregando...</div>
        @if($tab === 'summary' || ($case && $tab === 'executions'))
            <x-filament::section :collapsible="(bool) $case" :collapsed="(bool) $case" heading="Execuções por equipamento e serviço" icon="heroicon-o-clipboard-document-check">
                <div class="grid gap-4 grid-cols-2 lg:grid-cols-4">
                    @foreach (['Execuções registradas' => $itemCounts->sum(), 'Pendentes' => $itemCounts->get('pending', 0), 'Em execução' => $itemCounts->get('in_progress', 0), 'Executados' => $itemCounts->get('performed', 0)] as $label => $count)
                        <div><div class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</div><div class="text-2xl font-semibold">{{ $count }}</div></div>
                    @endforeach
                </div>
                @unless($case)
                    <div class="mt-4 flex flex-wrap gap-2">
                        <x-filament::button color="gray" size="sm" wire:click="$set('tab', 'executions')">Consultar execuções</x-filament::button>
                    </div>
                @endunless
            </x-filament::section>
            <x-filament::section :collapsible="(bool) $case" :collapsed="(bool) $case" heading="Quantidades planejadas" icon="heroicon-o-queue-list">
                <div class="divide-y divide-gray-200 dark:divide-white/10">
                    @foreach($planned as $line)
                        <div class="py-2 flex flex-wrap justify-between gap-2 text-sm"><span>{{ $line['service'] }} · {{ $line['unit'] }}</span><strong>{{ $quantity($line['quantity']) }}</strong></div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif
        @if($tab === 'executions')
            <x-filament::section heading="Itens planejados" icon="heroicon-o-clipboard-document-list">
                <div class="divide-y divide-gray-200 dark:divide-white/10">
                    @foreach($plannedLines as $line)
                        @php
                            $progress = $lineProgress[$line->id];
                            $latest = $line->coveredExecutions()->where('asset_id', $line->asset_id)->where('service_id', $line->service_id)->sortByDesc('id')->first();
                            $fulfilled = bccomp($progress['outstanding'], '0', 3) === 0;
                            $hasExcess = bccomp($progress['excess'], '0', 3) > 0;
                            $label = $hasExcess ? 'Acima do previsto' : ($fulfilled ? 'Executado' : ($progress['occurrences'] ? 'Saldo em aberto' : 'Pendente'));
                        @endphp
                        <div class="py-3 flex flex-wrap justify-between gap-3 text-sm">
                            <div class="min-w-0"><strong>{{ $line->planning_snapshot['service']['name'] }}</strong><p class="text-gray-500 wrap-anywhere dark:text-gray-400">{{ implode(' · ', array_filter([$line->planning_snapshot['asset']['internal_code'] ?? $line->planning_snapshot['type']['name'] ?? 'Sem equipamento', $line->planning_snapshot['asset']['tag'] ?? null, $line->planning_snapshot['asset']['name'] ?? null])) }}</p>
                                <p class="mt-1 text-gray-500 dark:text-gray-400">Previsto {{ $quantity($progress['planned']) }} · Executado {{ $quantity($progress['executed']) }} · Saldo {{ $quantity($progress['outstanding']) }}</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <x-filament::badge :color="$hasExcess ? 'warning' : ($fulfilled ? 'success' : ($progress['occurrences'] ? 'info' : 'gray'))">{{ $label }}</x-filament::badge>
                                @if($line->asset_id && $latest)
                                    <x-filament::button tag="a" size="sm" color="gray" :href="\App\Filament\Resources\WorkOrderResource::getUrl('execution-item', ['record' => $this->record, 'item' => $latest->id])">Abrir execução</x-filament::button>
                                @else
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
            <x-filament::section heading="Execuções registradas" icon="heroicon-o-check-circle">
                @can('recordExecution', $this->record)
                    <x-filament::button tag="a" color="gray" size="sm" icon="heroicon-m-plus" :href="\App\Filament\Resources\WorkOrderResource::getUrl('execution-item', ['record' => $this->record])">Adicionar equipamento ou serviço</x-filament::button>
                @endcan
                <div class="divide-y divide-gray-200 dark:divide-white/10">
                    @forelse($executionItems as $item)
                        <div class="grid gap-3 py-4 sm:grid-cols-2 lg:grid-cols-4">
                            <div class="min-w-0">
                                <a class="font-semibold text-primary-600 hover:underline dark:text-primary-300" href="{{ \App\Filament\Resources\WorkOrderResource::getUrl('execution-item', ['record' => $this->record, 'item' => $item->id]) }}">{{ $item->service_snapshot['name'] }}</a>
                                <p class="text-sm text-gray-500 wrap-anywhere dark:text-gray-400">{{ $item->asset_snapshot ? implode(' · ', array_filter(\Illuminate\Support\Arr::only($item->asset_snapshot, ['internal_code', 'name', 'tag', 'serial_number']))) : 'Sem equipamento identificado' }}</p>
                                @unless($item->asset_id)<p class="text-sm text-gray-500 dark:text-gray-400">Quantidade registrada: {{ $quantity($item->quantity) }}</p>@endunless
                            </div>
                            <div class="text-sm">{{ $item->responsible->user->name }}<p class="text-gray-500 dark:text-gray-400">{{ $item->execution->mode->getLabel() }} · {{ $item->location_snapshot['name'] }}</p></div>
                            <div class="text-sm"><span class="text-gray-500 dark:text-gray-400">Data de execução do serviço</span><p>{{ $item->performed_on?->format('d/m/Y') ?? '—' }}</p></div>
                            <div class="flex flex-wrap items-start content-start gap-2">
                                <x-filament::badge :color="$item->status->getColor()">{{ $item->status->getLabel() }}</x-filament::badge>
                                @if($item->repeated_from_item_id)<x-filament::badge color="gray">Repetição</x-filament::badge>@endif
                                @foreach($item->discrepancies as $difference)<x-filament::badge color="warning">{{ $difference->label() }}</x-filament::badge>@endforeach
                            </div>
                            @if($canCertificates)
                                @foreach($item->certificates as $certificate)
                                    @can('view', $certificate)
                                        @if($revision = $certificate->workingRevision)
                                            <div class="col-span-full flex flex-wrap items-center gap-2 text-sm">
                                                <x-filament::link icon="heroicon-o-document-check" :href="\App\Filament\Resources\CertificateResource::getUrl('edit', ['record' => $certificate->id])">
                                                    {{ $certificate->number ? 'Certificado '.$certificate->number->display_number : 'Abrir certificado' }}
                                                </x-filament::link>
                                                <x-filament::badge :color="\App\Enums\CertificateStatus::from($revision->status)->color()">{{ $revision->statusLabel() }}</x-filament::badge>
                                            </div>
                                        @endif
                                    @endcan
                                @endforeach
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-gray-500 dark:text-gray-400">Nenhum serviço individual registrado.</p>
                    @endforelse
                </div>
                {{ $executionItems->links() }}
            </x-filament::section>
        @endif
        @if($tab === 'comparison')
            @include('filament.work-orders.comparison')
        @endif
        @if($tab === 'revisions')
            @include('filament.work-orders.revisions')
        @endif
        @if($tab === 'closure')
            @include('filament.work-orders.closure')
        @endif
        @if($tab === 'history')
            <x-filament::section heading="Histórico operacional" icon="heroicon-o-clock">
                <div class="divide-y divide-gray-200 dark:divide-white/10">
                    @forelse($history as $event)
                        <div class="py-3 text-sm">
                            <p class="font-medium">{{ match($event->action) {
                                'work_order.opened' => 'OS liberada',
                                'work_order.completed' => 'OS concluída',
                                'work_order.disposition_recorded' => 'Destinação registrada',
                                'work_order.disposition_reversed' => 'Destinação revertida',
                                'work_order_revision.released' => 'Revisão liberada',
                                'service_execution_item.recorded' => 'Execução de serviço registrada',
                                'service_execution_item.updated' => 'Execução de serviço atualizada',
                                'execution_discrepancy.detected' => 'Divergência registrada',
                                'asset_custody_event.recorded' => 'Movimentação do equipamento · '.(\App\Enums\AssetCustodyEventType::tryFrom($event->after_data['event_type'] ?? '')?->getLabel() ?? 'Evento registrado'),
                                'work_order.execution_started' => 'Execução da OS iniciada',
                                'work_order.cancelled' => 'OS cancelada',
                                'work_order.draft_created' => 'Rascunho criado',
                                'work_order.planning_started' => 'OS aberta para planejamento',
                                'work_order.draft_updated' => 'Rascunho atualizado',
                                default => 'Registro operacional',
                            } }}</p>
                            <p class="text-gray-500 dark:text-gray-400">{{ $event->occurred_at->setTimezone($timezone)->format('d/m/Y H:i') }} · {{ $event->actor_name ?? 'Sistema' }}</p>
                            @if(in_array($event->action, ['work_order.disposition_recorded', 'work_order.disposition_reversed', 'work_order.completed'], true))
                                <p class="mt-1">{{ $event->after_data['event']['reason'] ?? $event->after_data['closure_reason'] ?? '' }}</p>
                                @if($reference = $event->after_data['authorization']['reference'] ?? null)<p class="text-gray-500 dark:text-gray-400">Autorização {{ $reference }}</p>@endif
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-gray-500 dark:text-gray-400">Nenhum evento registrado.</p>
                    @endforelse
                </div>
                {{ $history->links() }}
            </x-filament::section>
        @endif
    @endunless
    @if($draft || in_array($tab, ['summary', 'planning'], true))
    <x-filament::section>
        <x-slot name="heading">{{ $this->record->source_proposal_id ? 'Ordem de serviço vinculada à proposta' : 'Ordem de serviço direta' }} · Revisão {{ str_pad((string) ($plan['revision_no'] ?? 0), 2, '0', STR_PAD_LEFT) }}</x-slot>
        <x-slot name="afterHeader">
            @if($cancelled)
                <x-filament::badge color="danger">Cancelada</x-filament::badge>
            @else
                <x-filament::badge :color="$this->record->operational_status->getColor()">{{ $this->record->operational_status->getLabel() }}</x-filament::badge>
            @endif
        </x-slot>
        <x-slot name="description">
            @if($cancelled)
                A execução foi interrompida. O planejamento e o histórico permanecem disponíveis para consulta.
            @elseif($this->record->operational_status === \App\Enums\WorkOrderStatus::AwaitingOpening)
                O cliente já aprovou a proposta. A OS aguarda abertura pelo laboratório.
            @elseif($draft)
                O planejamento não autoriza a execução. {{ $pending ? 'Para liberar, complete o planejamento com '.implode(', ', $pending).'.' : 'Confira o planejamento antes de registrar a autorização.' }}
            @else
                Liberada por {{ $plan['released_by'] }} em {{ \Carbon\CarbonImmutable::parse($plan['released_at'])->setTimezone($plan['tenant']['timezone'])->format('d/m/Y H:i') }}. Revisão preservada para consulta.
            @endif
        </x-slot>
        <dl class="grid gap-5 text-sm sm:grid-cols-2 lg:grid-cols-3">
            @foreach (['Cliente' => $plan['customer']['legal_name'], 'Solicitante' => $plan['contact']['name'] ?? null, 'Local previsto para os serviços' => $plan['location']['name'] ?? null, 'Coordenador da OS' => $plan['coordinator'], 'Início previsto' => $date($plan['expected_start_date']), 'Entrega prevista' => $date($plan['expected_delivery_date']), 'Nº ou referência do pedido do cliente' => $plan['purchase_order_reference'], 'Motivo do atendimento' => $plan['direct_reason'], 'Descrição ou referência da solicitação' => $this->record->customer_request, 'Escopo do serviço' => $plan['scope'], 'Observações' => $plan['notes']] as $label => $value)
                @continue($label === 'Observações' && blank($value))
                <div class="min-w-0"><dt class="text-gray-500 dark:text-gray-400">{{ $label }}</dt><dd class="mt-1 font-medium whitespace-pre-line wrap-anywhere">{{ $value ?: '—' }}</dd></div>
            @endforeach
        </dl>
    </x-filament::section>
    @include('filament.work-orders.responsibilities', ['responsibilities' => $applied['responsibilities'] ?? []])
    @endif
    @if($draft || $tab === 'planning')
    <x-filament::section heading="Itens e serviços">
        <div class="divide-y divide-gray-200 text-sm dark:divide-white/10">
            @forelse($plan['items'] as $item)
                <div class="grid gap-3 py-4 first:pt-0 last:pb-0 sm:grid-cols-2 lg:grid-cols-3">
                    <div class="wrap-anywhere"><strong>{{ $item['service']['name'] }}</strong>
                        <p class="mt-1 text-gray-500 dark:text-gray-400">{{ \App\Enums\ServiceExecutionMode::from($item['planned_mode'])->getLabel() }} · {{ $item['location']['name'] ?? 'Local a definir' }}</p>
                    </div>
                    <div class="wrap-anywhere">{{ str_replace('.', ',', rtrim(rtrim($item['quantity'], '0'), '.')) }} × {{ $item['type']['name'] ?? $item['service']['billing_unit'] }}
                        <p class="mt-1 text-gray-500 dark:text-gray-400">{{ $item['asset'] ? implode(' · ', array_filter([$item['asset']['internal_code'], $item['asset']['name'], $item['asset']['tag'], $item['asset']['serial_number']])) : ($item['type'] ? 'Quantidade por tipo' : 'Sem equipamento') }}</p>
                    </div>
                    <div class="whitespace-pre-line wrap-anywhere">{{ $item['description'] !== $item['service']['name'] ? $item['description'] : '' }} {{ $item['notes'] }}</div>
                    @if(filled($item['technical_instructions'] ?? null))<p class="mt-2 whitespace-pre-line wrap-anywhere"><strong>Instruções técnicas</strong><br>{{ $item['technical_instructions'] }}</p>@endif
                </div>
            @empty
                <p class="text-gray-500 dark:text-gray-400">Nenhum item planejado.</p>
            @endforelse
        </div>
    </x-filament::section>
    @unless($draft)
        @php($approval = $plan['authorization'])
        <x-filament::section heading="Autorização operacional" icon="heroicon-o-shield-check">
            <p class="text-sm wrap-anywhere">{{ $approval['authorized_by_name'] }} · {{ \App\Actions\WorkOrders\ReleaseWorkOrder::METHODS[$approval['method']] }} · {{ $approval['reference'] }}</p>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Autorização em {{ \Carbon\CarbonImmutable::parse($approval['occurred_at'])->setTimezone($plan['tenant']['timezone'])->format('d/m/Y H:i') }} para o escopo desta revisão.</p>
        </x-filament::section>
    @endunless
    @endif
</x-filament-panels::page>
