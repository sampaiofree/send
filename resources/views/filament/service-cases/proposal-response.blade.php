@php
    use App\Actions\Proposals\RecordProposalDecision;
    use App\Filament\Resources\ServiceCaseResource;
    $decision = $issued->decision;
    $tenant = filament()->getTenant()->slug;
    $download = fn ($file) => route('private-files.download', ['tenant' => $tenant, 'identifier' => $file->identifier]);
    $expired = $issued->displayStatus() === 'expired';
@endphp
<div data-proposal-view="resposta" class="grid min-w-0 gap-5">
    @include('filament.service-cases.issued-proposal')
    <x-filament::section compact heading="Resposta do cliente" icon="heroicon-o-chat-bubble-left-ellipsis">
        @if($decision)
            <dl class="case-client-data grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div><dt>Decisão do cliente</dt><dd>{{ $decision->decision === 'approved' ? 'Aprovada' : 'Recusada' }}</dd></div>
                <div><dt>Quem respondeu pelo cliente</dt><dd>{{ $decision->authorized_by_name }}</dd></div>
                <div><dt>Data e hora da resposta</dt><dd>{{ $date($decision->decided_at) }}</dd></div>
                <div><dt>Meio de comunicação</dt><dd>{{ RecordProposalDecision::METHODS[$decision->method] }}</dd></div>
                <div><dt>Referência da resposta</dt><dd>{{ $decision->reference ?? '—' }}</dd></div>
                <div><dt>Registrada por</dt><dd>{{ $decision->actor->user->name }}</dd></div>
                @if(filled($decision->notes))
                    <div class="col-span-full"><dt>Observações</dt><dd class="whitespace-pre-line">{{ $decision->notes }}</dd></div>
                @endif
                @if($decision->evidence)
                    <div class="col-span-full"><dt>Comprovante</dt><dd><x-filament::link icon="heroicon-o-paper-clip" :href="$download($decision->evidence)">Baixar comprovante</x-filament::link></dd></div>
                @endif
            </dl>
        @else
            @if($expired)
                <p role="status" class="mb-4 text-sm text-warning-800 dark:text-warning-200">A validade terminou. Esta revisão só pode receber uma recusa.</p>
            @endif
            @if($case->allowsChanges() && $issued->status === 'awaiting_approval' && $issued->pdfFile && Gate::allows('recordDecision', $proposal))
                @unless($expired)
                    <p class="mb-4 text-sm text-gray-600 dark:text-gray-400">Registre a decisão comunicada pelo cliente. O primeiro aceite válido coloca a OS na fila de abertura.</p>
                @endunless
                @livewire(\App\Livewire\ServiceCases\CaseProposalDecision::class, ['caseId'=>$case->id, 'revisionId'=>$issued->id], key('decision-'.$case->id.'-'.$issued->id))
            @else
                <p class="text-sm">Nenhuma resposta registrada para esta revisão.</p>
            @endif
        @endif
        @if($decision?->decision === 'approved' && $order)
            <div class="mt-5 flex justify-end">
                <x-filament::button tag="a" icon="heroicon-o-clipboard-document-list"
                    :href="ServiceCaseResource::getUrl('view', ['record'=>$case, 'aba'=>'os'])">Ir para ordem de serviço</x-filament::button>
            </div>
        @elseif($decision?->decision === 'rejected' && Gate::allows('revise', $proposal))
            <div class="mt-5 flex justify-end">
                @if($proposal->draftRevision)
                    <x-filament::button tag="a" :href="ServiceCaseResource::getUrl('view', ['record'=>$case, 'aba'=>'proposta','subaba'=>'informacoes'])">Continuar revisão</x-filament::button>
                @else
                    {{ $this->newRevisionAction }}
                @endif
            </div>
        @endif
    </x-filament::section>
</div>
