    @php
        use App\Filament\Resources\{AssetCustodyEventResource,CertificateResource,CustomerRequestResource,ProposalResource,WorkOrderResource};
        use App\Services\Proposals\ProposalTotals;
        $orderUrl = $order ? WorkOrderResource::getUrl('view',['record'=>$order]) : null;
        $requestUrl = $request ? CustomerRequestResource::getUrl('view',['record'=>$request]) : null;
        $money = fn($amount) => ProposalTotals::format($amount);
        $date = fn($value) => $value?->timezone($zone)->format('d/m/Y H:i');
    @endphp
<x-filament-panels::page>
    @include('filament.service-cases.tabs')
    @if($applicationPending)
        <x-filament::section compact icon="heroicon-o-exclamation-triangle" icon-color="warning" heading="Aplicação pendente">
            <x-filament::link :href="$orderUrl">Conferir o plano e aplicar o aceite na OS</x-filament::link>
        </x-filament::section>
    @endif
    @if($commercial || $operational || $proposal?->draftRevision?->revision_no || ($plan?->status==='draft' && $plan->revision_no))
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
                    @if($proposal && $case->commercial_changes && Gate::allows('revise',$proposal)) {{ $this->prepareProposalAction }} @endif
                    @if($order && $case->planning_changes && Gate::allows('revise',$order)) {{ $this->prepareOrderAction }} @endif
                </div>
            </div>
        </x-filament::section>
    @endif
    @if($active==='atendimento')
        <x-filament::section compact collapsible heading="1. Cliente e solicitante" icon="heroicon-o-user-circle">
            <div class="flex flex-wrap items-start justify-between gap-3 text-sm">
                <div>
                    <strong>{{ $case->customer->legal_name }}</strong>
                    <p>{{ $working?->contact?->name ?? $request?->contact?->name ?? $released?->snapshot['contact']['name'] ?? 'Solicitante não informado' }}</p>
                    <p>{{ $working?->location?->name ?? $request?->location?->name ?? $released?->snapshot['location']['name'] ?? 'Sem unidade informada' }}</p>
                    @if($request?->notes)<p class="mt-2 whitespace-pre-line">{{ $request->notes }}</p>@endif
                </div>
                @if($request)
                    <x-filament::button tag="a" color="gray" :href="$requestUrl">Pedido e anexos</x-filament::button>
                @endif
            </div>
        </x-filament::section>
        <x-filament::section compact collapsible heading="2. Equipamentos e serviços" icon="heroicon-o-wrench-screwdriver" :description="count($lines) === 1 ? '1 item' : count($lines).' itens'">
            <div class="case-lines">
                @forelse($lines as $line)
                    @php($asset=$line['asset_snapshot']??$line['service_snapshot']['asset']??$line['planning_snapshot']['asset']??[])
                    <div>
                        <div><small>Serviço ou equipamento</small><strong>{{ $line['description'] ?? $line['equipment_label'] ?? 'A definir' }}</strong>
                            <p>{{ implode(' · ',array_filter([$line['service_snapshot']['type']['name']??$line['planning_snapshot']['type']['name']??null,$line['tag']??$asset['tag']??null,$asset['serial_number']??null,\App\Enums\ServiceClassification::tryFrom($line['classification_hint']??'')?->getLabel(),$line['service_snapshot']['service']['billing_unit']??$line['planning_snapshot']['service']['billing_unit']??null])) }}</p>
                            @if(!empty($line['technical_instructions']))<p class="whitespace-pre-line">{{ $line['technical_instructions'] }}</p>@endif
                        </div>
                        <div><small>Modalidade</small>{{ match($line['planned_mode']??null){'field'=>'Campo','laboratory'=>'Laboratório',default=>'A definir'} }}</div>
                        <div><small>Quantidade</small>{{ rtrim(rtrim(number_format($line['quantity'],3,',','.'),'0'),',') }}</div>
                        @if($proposal && isset($line['unit_price']))
                            <div><small>Valor unitário</small>{{ $money($line['unit_price']) }}
                                <small>Total do item</small>{{ $money($line['line_total']??$working->items[$loop->index]->line_total) }}
                            </div>
                        @endif
                    </div>
                @empty
                    <p>Ainda não há itens identificados.</p>
                @endforelse
            </div>
        </x-filament::section>
        @if($proposal)
            <x-filament::section compact collapsible collapsed heading="3. Condições comerciais" :description="($case->commercial_changes || $proposal->draftRevision ? 'Total em elaboração · ' : 'Total da proposta · ').$money($workingData['grand_total']??$working->grand_total)">
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    @foreach(['valid_until'=>'Validade','payment_terms'=>'Pagamento','freight_terms'=>'Frete','delivery_terms'=>'Prazo','technical_scope'=>'Escopo','supplier_responsibilities'=>'Responsabilidades da empresa','customer_responsibilities'=>'Responsabilidades do cliente','commercial_conditions'=>'Condições adicionais','notes'=>'Observações'] as $field=>$label)
                        @if(filled($workingData[$field]??null))<div><dt class="font-semibold">{{ $label }}</dt><dd class="whitespace-pre-line">{{ $workingData[$field] }}</dd></div>@endif
                    @endforeach
                </dl>
            </x-filament::section>
        @endif
        @if($order)
            <x-filament::section compact collapsible collapsed heading="4. Informações operacionais" :description="($order->coordinator?->user->name??'Sem responsável').' · '.$order->operational_status->getLabel()">
                <div class="grid gap-3 text-sm">
                    <p>Previsão de entrega · {{ ($planning ? $planning['expected_delivery_date'] : $plan?->expected_delivery_date) ?: 'A definir' }}</p>
                    <p>Observação interna do laboratório · {{ ($planning ? $planning['notes'] : $plan?->notes) ?: '—' }}</p>
                    <div>
                        @if(Gate::allows('revise',$order) && !$order->draftRevision) {{ $this->planningAction }} @endif
                        @if(Gate::allows('update',$order))<x-filament::button tag="a" :href="WorkOrderResource::getUrl('edit',['record'=>$order])">Completar planejamento</x-filament::button>@endif
                        <x-filament::button tag="a" color="gray" :href="$orderUrl">Consultar OS</x-filament::button>
                    </div>
                </div>
            </x-filament::section>
        @endif
        @if($proposal)
            <x-filament::section compact collapsible collapsed heading="5. Análise crítica" description="Registro externo">
                <p class="text-sm">Consulte a análise externa correspondente à revisão {{ $working->displayNumber() }}. O sistema não confirma a conclusão dessa análise.</p>
            </x-filament::section>
            <x-filament::section compact collapsible collapsed heading="6. Aprovação do cliente" :description="($issued?->statusLabel()??'Proposta em preparação').($approved?' · Aceite rev. '.$approved->displayNumber().' · '.$money($approved->grand_total):'')">
                @if($approved)
                    <p>Proposta {{ $proposal->number->display_number }} · revisão {{ $approved->displayNumber() }} · {{ $money($approved->grand_total) }} · {{ $date($approved->decision?->decided_at) }}</p>
                    <p>{{ $approved->decision?->reference }}</p>
                @endif
                @if($issued)<x-filament::link :href="ProposalResource::getUrl('view',['record'=>$proposal,'revision'=>$issued->id])">Consultar resposta da revisão {{ $issued->displayNumber() }}</x-filament::link>@endif
            </x-filament::section>
        @endif
    @elseif($active==='recebimento')
        <x-filament::section heading="Custódia por equipamento">
            <div class="flex flex-wrap gap-3">
                @if($direct) {{ $this->startReceiptAction }} @endif
                @if($request && Gate::allows('receive',$request)) {{ $this->receiveAction }} @endif
                @if($order || $request)
                    <x-filament::button tag="a" color="gray" :href="AssetCustodyEventResource::getUrl('index',['filters'=>[($order?'work_order_id':'customer_request_id')=>['value'=>($order??$request)->id]]])">Recebimentos e devoluções</x-filament::button>
                @endif
            </div>
            @forelse($events as $event)
                <p class="mt-3">{{ $event->event_type->getLabel() }} · {{ $event->asset->tag??$event->asset->internal_code }} · {{ $date($event->occurred_at) }} · {{ $event->recordedBy->user->name }} · {{ $event->condition_notes }}</p>
            @empty <p class="mt-3">Nenhuma movimentação registrada.</p> @endforelse
        </x-filament::section>
    @elseif($active==='execucao')
        <x-filament::section heading="Plano liberado">
            @if($released)
                <p>OS {{ $order->number->display_number }} · rev. {{ $released->displayNumber() }} · {{ $order->coordinator?->user->name }}</p>
                @foreach($released->items as $line)<p class="mt-2">{{ $line->quantity }} × {{ $line->description }} · {{ $line->technical_instructions }}</p>@endforeach
                @foreach($order->executions()->with('responsible.user','revision')->get() as $visit)
                    <p class="mt-2">Visita · {{ $date($visit->started_at) }} · {{ $visit->responsible->user->name }} · rev. {{ $visit->revision->displayNumber() }}</p>
                @endforeach
                <div class="mt-3 flex flex-wrap gap-2">
                    <x-filament::button tag="a" color="gray" :href="$orderUrl">Visitas e pendências</x-filament::button>
                    @can('recordExecution',$order)<x-filament::button tag="a" :href="WorkOrderResource::getUrl('execution-item',['record'=>$order])">Registrar execução</x-filament::button>@endcan
                </div>
            @else <p>A execução depende da liberação da OS.</p> @endif
        </x-filament::section>
    @else
        @include('filament.service-cases.documents')
    @endif
</x-filament-panels::page>
