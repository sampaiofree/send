@php
    use App\Filament\Resources\{CertificateResource,ProposalResource,ServiceCaseResource,WorkOrderResource};
    $documents=collect();
    $history=$active==='historico'?\App\Services\ServiceCases\CaseHistory::events($case,$request,$proposal,$order):collect();
    $history->push([$case->created_at,'Abertura do atendimento',$case->owner->user->name,null]);
    foreach($proposal?->revisions??[] as $v){
        $label='Proposta '.($proposal->number?->display_number??$case->display_number).' · rev. '.$v->displayNumber();
        $url = $v->status === 'draft'
            ? ServiceCaseResource::proposalUrl($case, 'visualizar')
            : ProposalResource::getUrl('view', ['record' => $proposal, 'revision' => $v->id]);
        $group = $proposal->isCancelled() ? 2 : ($v->status === 'draft' ? 0 : ($v->id === $issued?->id ? 1 : 2));
        $status = $proposal->isCancelled() && !$v->decision ? ($v->status === 'draft' ? 'Rascunho arquivado' : 'Proposta cancelada') : $v->statusLabel();
        $documents->push([$group,$label,$status,$v->formalized_at??$v->created_at,$url,'proposal' => $v]);
        $history->push([$v->created_at,$label.' · preparação',$v->creator->user->name,$v->change_reason]);
        if($v->formalized_at) $history->push([$v->formalized_at,$label.' · emissão',$v->formalizer->user->name,null]);
        if($v->decision) $history->push([$v->decision->decided_at,$label.' · '.$v->statusLabel(),$v->decision->actor->user->name,$v->decision->reference]);
    }
    foreach($order?->revisions??[] as $v){
        $label='OS '.($order->number?->display_number??$case->display_number).' · rev. '.$v->displayNumber();
        $url=$v->status==='draft' && !$v->revision_no?$orderUrl:WorkOrderResource::getUrl('revision',['record'=>$order,'revision'=>$v]);
        $documents->push([$v->status==='draft'?0:($v->id===$released?->id?1:2),$label,$v->state()->getLabel(),$v->released_at??$v->created_at,$url,'order' => $v]);
        $history->push([$v->created_at,$label.' · preparação',$v->creator->user->name,$v->change_reason]);
        if($v->released_at) $history->push([$v->released_at,$label.' · liberação',$v->releaser->user->name,null]);
    }
@endphp
@if($active==='historico')
    <x-filament::section heading="Histórico do atendimento">
        <ol class="divide-y divide-gray-200 text-sm wrap-anywhere dark:divide-white/10">
            @foreach($history->sortByDesc(0) as [$time,$label,$actor,$reason])
                <li class="space-y-1 py-3 first:pt-0 last:pb-0">
                    <strong>{{ $label }}</strong>
                    <p class="text-gray-600 dark:text-gray-300">{{ $date($time) }} · {{ $actor }}</p>
                    @if($reason)<p class="whitespace-pre-line">{{ $reason }}</p>@endif
                </li>
            @endforeach
        </ol>
    </x-filament::section>
@else
    @if($request)
        <x-filament::section compact heading="Anexos da solicitação" icon="heroicon-o-paper-clip">
            <x-slot name="afterHeader">
                @can('update', $request)
                    {{ $this->attachAction }}
                @endcan
            </x-slot>
            @include('filament.customer-requests.attachments')
            <div class="mt-3">
                <x-filament::link :href="ServiceCaseResource::requestUrl($case)" icon="heroicon-o-document-text">Consultar solicitação</x-filament::link>
            </div>
        </x-filament::section>
    @endif
    @if(!$request && $documents->isEmpty() && $certificates->isEmpty())
        <x-filament::section compact heading="Documentos" icon="heroicon-o-document-duplicate">
            <p class="text-sm text-gray-500 dark:text-gray-400">Nenhum documento disponível.</p>
        </x-filament::section>
    @endif
    @foreach(['Em preparação','Emitidos ou liberados','Histórico de revisões'] as $group=>$title)
        @if($documents->where(0,$group)->isNotEmpty())
            <x-filament::section compact :heading="$title">
                @foreach($documents->where(0,$group)->sortByDesc(3) as $doc)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 py-3 text-sm wrap-anywhere first:pt-0 last:border-0 last:pb-0 dark:border-white/10">
                        <div><strong>{{ $doc[1] }}</strong><p>{{ $doc[2] }} · {{ $date($doc[3]) }}</p></div>
                        @if(isset($doc['proposal']) && !$proposal->isCancelled() && $doc['proposal']->id === $proposal->draftRevision?->id && !$case->commercial_changes && !$proposal->draftRevision->reviewWarning())
                            <x-filament::link icon="heroicon-o-document-text" target="_blank" rel="noopener"
                                :href="route('proposals.document', ['tenant' => filament()->getTenant()->slug, 'proposal' => $proposal->id, 'revision' => $doc['proposal']->id])">Prévia PDF</x-filament::link>
                        @endif
                        @if(isset($doc['order']) && $doc['order']->document)
                            @if($doc['order']->document->file)
                                <x-filament::link :href="route('private-files.download',['tenant'=>filament()->getTenant()->slug,'identifier'=>$doc['order']->document->file->identifier])">Baixar PDF da OS</x-filament::link>
                            @else
                                <p>Arquivo pendente</p>
                                @can('release',$order) {{ ($this->generatePdfAction)(['revision'=>$doc['order']->id]) }} @endcan
                            @endif
                        @endif
                        <x-filament::link :href="$doc[4]">{{ isset($doc['order'])?'Abrir revisão da OS':'Abrir proposta' }}</x-filament::link>
                    </div>
                @endforeach
            </x-filament::section>
        @endif
    @endforeach
    @foreach($certificates as $certificate)
        <x-filament::link :href="CertificateResource::getUrl('edit',['record'=>$certificate, 'origem'=>'documentos'])">Certificado ou laudo · {{ $certificate->number?->display_number??'Em elaboração' }}</x-filament::link>
    @endforeach
@endif
