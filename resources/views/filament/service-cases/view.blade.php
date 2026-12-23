    @php
        use App\Filament\Resources\{ProposalResource,ServiceCaseResource,WorkOrderResource};
        use App\Services\Proposals\ProposalTotals;
        $orderUrl = $order ? WorkOrderResource::getUrl('view',['record'=>$order]) : null;
        $money = fn($amount) => ProposalTotals::format($amount);
        $date = fn($value) => $value?->timezone($zone)->format('d/m/Y H:i');
        $day = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->format('d/m/Y') : 'A definir';
        $quantity = fn ($value) => str_replace('.', ',', str_contains((string) $value, '.') ? rtrim(rtrim((string) $value, '0'), '.') : (string) $value);
    @endphp
<x-filament-panels::page>
    @if($active !== 'fluxo')
        @include('filament.service-cases.advance')
    @endif
    @if(!$case->allowsChanges())
        <x-filament::section compact heading="Encerramento anterior">
            <p class="text-sm">{{ $date($case->closed_at) }} @if($case->closedBy) · {{ $case->closedBy->user->name }} @endif</p>
            @if($case->closure_reason && (!$case->proposal_id || app(\App\Services\Tenancy\TenantContext::class)->hasFullAccess()))
                <p class="mt-1 text-sm wrap-anywhere"><strong>Justificativa do cancelamento</strong> · {{ $case->closure_reason }}</p>
            @endif
        </x-filament::section>
    @endif
    @if($active !== 'fluxo' && $applicationPending)
        <x-filament::section compact icon="heroicon-o-exclamation-triangle" icon-color="warning" heading="Aplicação pendente">
            <x-filament::link :href="$orderUrl">Conferir o plano e aplicar o aceite na OS</x-filament::link>
        </x-filament::section>
    @endif
    @if($case->allowsChanges() && !in_array($active, ['os', 'fluxo'], true) && ($commercial || $operational || $proposal?->draftRevision?->revision_no || ($plan?->status==='draft' && $plan->revision_no)))
        <x-filament::section compact icon="heroicon-o-exclamation-triangle" icon-color="warning"
            :heading="$commercial && $operational ? 'A mudança afeta a proposta e a OS' : ($commercial ? 'A proposta precisa de revisão' : ($operational ? 'A OS precisa de revisão' : 'Revisão em preparação'))">
            <div class="grid gap-3 text-sm">
                @if($released && $commercial && !$operational)<p>A OS rev. {{ $released->displayNumber() }} permanece liberada sem alteração.</p>
                @elseif($released)<p>A execução continua vinculada à OS rev. {{ $released->displayNumber() }} até nova liberação.</p>@endif
                @if($commercial && $operational)<p>O novo escopo depende do aceite do cliente e da liberação da revisão da OS.</p>@endif
                @if($proposal?->draftRevision)<p>Proposta rev. {{ $proposal->draftRevision->displayNumber() }} em elaboração.
                    <x-filament::link :href="ProposalResource::getUrl('view',['record'=>$proposal,'revision'=>$proposal->draftRevision->id])">Conferir rascunho</x-filament::link></p>@endif
                @if($plan?->status==='draft')<p>OS rev. {{ $plan->displayNumber() }} em elaboração.</p>@endif
                @if($commercial || $operational)
                    <details>
                        <summary class="cursor-pointer font-semibold">Ver alterações</summary>
                        @foreach([['Proposta',$issued,$commercial],['OS',$released,$operational]] as [$title,$base,$diff])
                            @if($diff)
                                <h3 class="mt-3 font-semibold">{{ $title }} · revisão {{ $base->displayNumber() }}</h3>
                                @foreach($diff as [$field,$before,$after])
                                    <p class="mt-1 break-words">{{ $field }} · {{ filled($before)?$before: '—' }} → <strong>{{ filled($after)?$after: '—' }}</strong></p>
                                @endforeach
                            @endif
                        @endforeach
                    </details>
                @endif
                <div class="flex flex-wrap gap-2">
                    @if($proposal && $case->commercial_changes && $advance?->getName() !== 'prepareProposal' && Gate::allows('revise',$proposal)) {{ $this->prepareProposalAction }} @endif
                    @if($order && $case->planning_changes && Gate::allows('revise',$order)) {{ $this->prepareOrderAction }} @endif
                </div>
            </div>
        </x-filament::section>
    @endif
    @if($active==='atendimento')
        <x-filament::section compact collapsible class="case-editable" heading="Cliente e solicitante" icon="heroicon-o-user-circle">
            <x-slot name="afterHeader">
                <div class="case-customer-actions flex items-center sm:gap-2">
                    @if($edit['request'])
                        <x-filament::link :href="ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'atendimento'])" color="gray">Voltar à consulta</x-filament::link>
                    @else
                        {{ $this->customerDetailsAction }}
                        @if($edit['contact'])
                            <x-filament::button tag="a" :href="$edit['contact']" color="gray" size="sm" labeled-from="sm" icon="heroicon-o-pencil-square" aria-label="Editar solicitante e local">Editar</x-filament::button>
                        @else
                            {{ $this->editRequestAction }}
                        @endif
                    @endif
                    @if($request && Gate::allows('cancel', $request))
                        <div x-data="{ editing: false }" x-on:case-editing.window="editing = $event.detail" x-bind:inert="editing" class="inert:opacity-50">
                            <x-filament-actions::group :actions="[$this->cancelRequestAction]" label="Mais opções do atendimento" icon="heroicon-m-ellipsis-vertical" color="gray" icon-button />
                        </div>
                    @endif
                </div>
            </x-slot>
            @if($edit['request'])
                @livewire(\App\Filament\Resources\CustomerRequestResource\Pages\EditCustomerRequest::class, ['record' => $request->id, 'caseDetailsOnly' => true], key('request-details-'.$request->id.'-'.$request->version))
            @else
                <dl class="case-client-data grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div><dt>Cliente</dt><dd>{{ $case->customer->legal_name }}</dd></div>
                    <div><dt>Solicitante</dt><dd>{{ $contactName ?? 'Não informado' }}</dd></div>
                    <div><dt>Unidade ou instalação</dt><dd>{{ $locationName ?? 'Não informada' }}</dd></div>
                    @if($request || $working)
                        <div><dt>Modalidade padrão</dt><dd>{{ \App\Services\PlannedMode::OPTIONS[$working ? ($workingData['default_mode'] ?? null) : $request->default_mode] ?? 'A definir' }}</dd></div>
                    @endif
                    @if(filled($request?->notes))
                        <div class="col-span-full"><dt>Observações gerais</dt><dd class="whitespace-pre-line">{{ $request->notes }}</dd></div>
                    @endif
                    @if($case->allowsChanges() && $request?->cancellation_reason)
                        <div class="col-span-full"><dt>Justificativa do cancelamento</dt><dd class="whitespace-pre-line">{{ $request->cancellation_reason }}</dd></div>
                    @endif
                </dl>
            @endif
            @if($request && Gate::allows('cancel', $request) && $blocker = $this->cancelRequestAction->getTooltip())
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-300" role="status">{{ $blocker }}</p>
            @endif
        </x-filament::section>
        @if($request)
            <x-filament::section compact collapsible class="case-editable" heading="Anexos" icon="heroicon-o-paper-clip">
                <x-slot name="afterHeader">
                    @can('update', $request)
                        <div x-data="{ editing: false }" x-on:case-editing.window="editing = $event.detail" x-bind:inert="editing" class="inert:opacity-50">
                            {{ $this->attachAction }}
                        </div>
                    @endcan
                </x-slot>
                @include('filament.customer-requests.attachments')
            </x-filament::section>
        @endif
        @if($proposal)
            <x-filament::section compact collapsible class="case-editable" heading="Condições comerciais" :description="$working->hasPendingPrices() ? 'Total a definir' : ($case->commercial_changes || $proposal->draftRevision ? 'Total em elaboração · ' : 'Total da proposta · ').$money($workingData['grand_total']??$working->grand_total)">
                <x-slot name="afterHeader">
                    @if($edit['terms'])
                        <x-filament::button tag="a" :href="$edit['terms']" color="gray" size="sm" icon="heroicon-o-pencil-square" aria-label="Editar condições comerciais">Editar</x-filament::button>
                    @endif
                </x-slot>
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    @foreach(['valid_until'=>'Validade','payment_terms'=>'Pagamento','freight_terms'=>'Frete','delivery_terms'=>'Prazo','technical_scope'=>'Escopo','supplier_responsibilities'=>'Responsabilidades da empresa','customer_responsibilities'=>'Responsabilidades do cliente','commercial_conditions'=>'Condições adicionais','notes'=>'Observações'] as $field=>$label)
                        @if(filled($workingData[$field]??null))<div><dt class="font-semibold">{{ $label }}</dt><dd class="whitespace-pre-line">{{ $field === 'valid_until' ? $day($workingData[$field]) : $workingData[$field] }}</dd></div>@endif
                    @endforeach
                </dl>
            </x-filament::section>
        @endif
        @if($order)
            <x-filament::section compact collapsible class="case-editable" heading="Informações operacionais" :description="($order->coordinator?->user->name??'Sem responsável').' · '.$order->operational_status->getLabel()">
                <x-slot name="afterHeader">
                    @if($edit['order'])
                        <x-filament::button tag="a" :href="$edit['order']" color="gray" size="sm" icon="heroicon-o-pencil-square" aria-label="Editar planejamento">Editar</x-filament::button>
                    @elseif(Gate::allows('revise', $order) && !$order->draftRevision)
                        {{ $this->planningAction }}
                    @endif
                </x-slot>
                <div class="grid gap-3 text-sm">
                    @if($case->internal_assignee_id || $case->internal_delivery_date)
                        <p>Acompanhamento interno · {{ $case->internalAssignee?->user->name ?? 'Sem responsável' }} · Entrega {{ $case->internal_delivery_date ? \Carbon\Carbon::parse($case->internal_delivery_date)->format('d/m/Y') : 'a definir' }}</p>
                    @endif
                    <p>Previsão de entrega na OS · {{ $day($planning ? $planning['expected_delivery_date'] : $plan?->expected_delivery_date) }}</p>
                    <p>Observação interna do laboratório · {{ ($planning ? $planning['notes'] : $plan?->notes) ?: '—' }}</p>
                    <div class="flex flex-wrap items-center gap-2">
                        <x-filament::button tag="a" color="gray" :href="$orderUrl">Consultar OS</x-filament::button>
                        {{ $this->followUpAction }}
                    </div>
                </div>
            </x-filament::section>
        @endif
        @if($proposal)
            <x-filament::section compact collapsible heading="Análise crítica" description="Registro externo">
                <p class="text-sm">Consulte a análise externa correspondente à revisão {{ $working->displayNumber() }}. O sistema não confirma a conclusão dessa análise.</p>
            </x-filament::section>
            <x-filament::section compact collapsible heading="Aprovação do cliente" :description="($issued?->statusLabel()??'Proposta em preparação').($approved?' · Aceite rev. '.$approved->displayNumber().' · '.$money($approved->grand_total):'')">
                @if($approved)
                    <p>Proposta {{ $proposal->number->display_number }} · revisão {{ $approved->displayNumber() }} · {{ $money($approved->grand_total) }} · {{ $date($approved->decision?->decided_at) }}</p>
                    <p>{{ $approved->decision?->reference }}</p>
                @endif
                @if($issued)
                    <x-filament::link :href="ProposalResource::getUrl('view',['record'=>$proposal,'revision'=>$issued->id])">Consultar resposta da revisão {{ $issued->displayNumber() }}</x-filament::link>
                @else
                    <p class="text-sm text-gray-500 dark:text-gray-400">A proposta ainda não foi emitida.</p>
                @endif
            </x-filament::section>
        @endif
    @elseif($active==='fluxo')
        @include('filament.service-cases.flow')
    @elseif($active==='itens')
        @php($source = $proposal ?? $order ?? $request)
        @if($edit['items'])
            @livewire($edit['items'], ['record' => $source->id, 'caseItemsOnly' => true], key($edit['items'].'-'.$source->id.'-'.$request?->status->value))
        @else
            @include('filament.service-cases.items-table', ['editable' => false, 'customer' => $case->customer, 'defaultMode' => $workingData['default_mode'] ?? $plan?->default_mode ?? $request?->default_mode])
        @endif
    @elseif($active==='proposta')
        @if($working)
            @include('filament.service-cases.proposal')
        @else
            <x-filament::empty-state icon="heroicon-o-document-text" heading="Proposta ainda não criada"
                :description="match (true) {
                    !$case->allowsChanges() => null,
                    $request?->status === \App\Enums\CustomerRequestStatus::Draft => 'Primeiro, encaminhe a solicitação ao comercial.',
                    default => 'O rascunho aparecerá aqui quando o comercial iniciar a proposta.',
                }" />
        @endif
    @elseif($active==='os')
        @if($sheet)
            @include('filament.service-cases.work-order')
        @else
            <x-filament::empty-state icon="heroicon-o-clipboard-document-list" heading="Ordem de serviço ainda não criada"
                :description="$case->allowsChanges() && !$approved ? 'O sistema criará a OS em rascunho quando o aceite do cliente for registrado na proposta.' : null" />
        @endif
    @elseif($active==='recebimento')
        @if($direct)
            <x-filament::section heading="Recebimentos e devoluções">
                {{ $this->startReceiptAction }}
            </x-filament::section>
        @else
            <div id="case-custody" tabindex="-1" class="min-w-0 scroll-mt-44">
                @livewire(\App\Livewire\ServiceCases\CaseCustody::class, ['caseId' => $case->id], key('custody-'.$case->id))
            </div>
        @endif
    @elseif($active==='certificados')
        <div id="case-certificates" tabindex="-1" class="min-w-0 scroll-mt-44">
            @livewire(\App\Livewire\ServiceCases\CaseCertificates::class, ['caseId' => $case->id], key('certificates-'.$case->id))
        </div>
    @elseif($active==='execucao')
        <x-filament::section :heading="$order?->operational_status === \App\Enums\WorkOrderStatus::Cancelled ? 'OS cancelada' : 'Plano liberado'">
            @if($order?->operational_status === \App\Enums\WorkOrderStatus::Cancelled)
                <p class="mb-2 text-sm">A execução foi interrompida. As movimentações anteriores permanecem no histórico.</p>
            @endif
            @if($released)
                <p class="text-sm text-gray-600 dark:text-gray-300">OS {{ $order->number->display_number }} · rev. {{ $released->displayNumber() }} · {{ $order->coordinator?->user->name }}</p>
                <ul class="my-3 divide-y divide-gray-200 border-y border-gray-200 text-sm dark:divide-white/10 dark:border-white/10">
                    @foreach($released->items as $line)
                        <li class="space-y-1 py-3">
                            <p class="font-semibold tabular-nums">{{ $quantity($line->quantity) }} × {{ $line->description }}</p>
                            @if(filled($line->technical_instructions))
                                <p class="whitespace-pre-line"><strong>Instruções técnicas</strong> · {{ $line->technical_instructions }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @foreach($order->executions()->with('responsible.user','revision')->get() as $visit)
                    <p class="mt-2 text-sm">Visita · {{ $date($visit->started_at) }} · {{ $visit->responsible->user->name }} · rev. {{ $visit->revision->displayNumber() }}</p>
                @endforeach
                <div class="mt-3 flex flex-wrap gap-2">
                    <x-filament::button tag="a" color="gray" :href="$orderUrl">Visitas e pendências</x-filament::button>
                    @if($current['advance'] !== \App\Enums\CaseAdvance::StartExecution)
                        @can('recordExecution',$order)<x-filament::button tag="a" :href="WorkOrderResource::getUrl('execution-item',['record'=>$order])">Registrar execução</x-filament::button>@endcan
                    @endif
                </div>
            @elseif($order?->operational_status !== \App\Enums\WorkOrderStatus::Cancelled)
                <p>A execução depende da liberação da OS.</p>
            @endif
        </x-filament::section>
    @else
        @include('filament.service-cases.documents')
    @endif
</x-filament-panels::page>
