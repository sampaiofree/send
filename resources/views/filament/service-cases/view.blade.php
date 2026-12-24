    @php
        use App\Filament\Resources\{ServiceCaseResource,WorkOrderResource};
        use App\Services\Proposals\ProposalTotals;
        $orderUrl = $order ? ServiceCaseResource::orderUrl($case, 'visualizar') : null;
        $money = fn($amount) => ProposalTotals::format($amount);
        $date = fn($value) => $value?->timezone($zone)->format('d/m/Y H:i');
        $day = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->format('d/m/Y') : 'A definir';
        $quantity = fn ($value) => str_replace('.', ',', str_contains((string) $value, '.') ? rtrim(rtrim((string) $value, '0'), '.') : (string) $value);
    @endphp
<x-filament-panels::page>
    @if($active === 'solicitacao')
        <div>
            <x-filament::link :href="ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'documentos'])" icon="heroicon-o-arrow-left">Voltar aos documentos</x-filament::link>
        </div>
        @include('filament.customer-requests.details', ['timezone' => $zone, 'inCase' => true])
        @if($request->files->isNotEmpty())
            <x-filament::section compact heading="Anexos da solicitação" icon="heroicon-o-paper-clip">
                @include('filament.customer-requests.attachments')
            </x-filament::section>
        @endif
    @elseif($active === 'enviar')
        <div data-proposal-view="enviar" class="grid min-w-0 gap-5">
            @include('filament.service-cases.issued-proposal')
            @livewire(\App\Livewire\ServiceCases\CaseProposalDelivery::class, ['caseId'=>$case->id, 'revisionId'=>$issued->id], key('delivery-'.$case->id.'-'.$issued->id))
        </div>
    @elseif($active === 'cliente')
        @include('filament.service-cases.advance')
        @include('filament.service-cases.customer-details', $customerDetails)
    @elseif($active === 'resposta')
        @include('filament.service-cases.proposal-response')
    @else
    @if($active !== 'fluxo' && !($showProposalForm && $proposal?->draftRevision))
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
            @if($active === 'os')
                <div class="flex flex-wrap items-center justify-between gap-2 text-sm" x-data="{ editing: false }" x-on:case-editing.window="editing = $event.detail">
                    <p>O planejamento precisa ser conciliado com o aceite comercial vigente.</p>
                    <div x-bind:inert="editing" class="inert:opacity-50">{{ $this->applyCommercialAction }}</div>
                </div>
            @else
                <x-filament::link :href="$orderUrl">Conferir o plano e aplicar o aceite na OS</x-filament::link>
            @endif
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
                    <x-filament::link :href="ServiceCaseResource::proposalUrl($case, 'visualizar')">Conferir rascunho</x-filament::link></p>@endif
                @if($plan?->status==='draft' && $order->operational_status !== \App\Enums\WorkOrderStatus::AwaitingOpening)<p>OS rev. {{ $plan->displayNumber() }} em elaboração.</p>@endif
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
        @include('filament.service-cases.summary')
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
            @if(($warning = $working->reviewWarning()) && ! $advance?->isDisabled())
                <div role="alert" class="rounded-lg bg-warning-50 p-3 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-200">{{ $warning }}</div>
            @endif
            @if($showProposalForm)
                @include('filament.service-cases.proposal-information')
            @else
                @include('filament.service-cases.proposal')
            @endif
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
                :description="$case->allowsChanges() && !$approved ? 'A OS entrará na fila de abertura quando o aceite do cliente for registrado na proposta.' : null" />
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
                    <x-filament::button tag="a" color="gray" :href="WorkOrderResource::getUrl('view', ['record' => $order, 'tab' => 'executions'])">Visitas e pendências</x-filament::button>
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
    @endif
</x-filament-panels::page>
