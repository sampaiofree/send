@php
    $tenant = filament()->getTenant()->slug;
    $draftNotice = $active === 'resposta' && !$proposal->isCancelled()
        ? \App\Filament\Support\ProposalDecisionFields::draftNotice($proposal, $issued)
        : null;
    if ($active === 'enviar' && ! $proposal->isCancelled() && $issued->displayStatus() === 'awaiting_approval' && $proposal->draftBlocksApproval()) {
        $draftNotice = \App\Models\Proposal::DRAFT_DELIVERY_BLOCKER;
    }
@endphp
<x-filament::section compact class="case-issued-proposal" data-issued-proposal aria-labelledby="issued-proposal-heading">
    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
        <h2 id="issued-proposal-heading" class="flex min-w-0 items-center gap-2 text-base font-semibold text-[#203b56] dark:text-primary-100">
            <x-filament::icon icon="heroicon-o-document-text" class="size-5 shrink-0 text-[#365c81] dark:text-sky-300"/>
            <span class="wrap-anywhere">Proposta emitida nº {{ $proposal->number->display_number }}</span>
        </h2>
        <x-filament::badge color="gray"><abbr title="Revisão" class="no-underline">Rev.</abbr> {{ $issued->displayNumber() }}</x-filament::badge>
        @unless($proposal->isCancelled() || $draftNotice)
            <x-filament::badge :color="$issued->statusColor()">{{ $issued->statusLabel() }}</x-filament::badge>
        @endunless
    </div>
    <div class="issued-proposal-details">
        <dl class="case-client-data">
            <div><dt>Emissão</dt><dd>{{ $day($issued->issue_date) }}</dd></div>
            <div><dt>Válida até</dt><dd>{{ $day($issued->valid_until) }}</dd></div>
            <div class="issued-proposal-total"><dt>Valor total</dt><dd>{{ $money($issued->grand_total) }}</dd></div>
        </dl>
        @if($issued->pdfFile)
            <div class="issued-proposal-actions">
                <x-filament::button tag="a" color="gray" size="sm" icon="heroicon-o-eye" target="_blank"
                    :href="route('proposals.document', ['tenant' => $tenant, 'proposal' => $proposal->id, 'revision' => $issued->id])">Visualizar proposta</x-filament::button>
                <x-filament::button tag="a" color="gray" size="sm" icon="heroicon-o-arrow-down-tray" download
                    :href="route('private-files.download', ['tenant' => $tenant, 'identifier' => $issued->pdfFile->identifier])">Baixar PDF</x-filament::button>
            </div>
        @endif
    </div>
    @if($draftNotice)
        <x-filament::callout color="warning" icon="heroicon-o-pencil-square" role="status" class="mt-3" :description="$draftNotice" data-draft-approval-block />
    @elseif(!$proposal->isCancelled() && ($proposal->draftRevision || $case->commercial_changes))
        <p class="mt-3 rounded-lg bg-warning-50 p-3 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-200" role="status">
            Há alterações em elaboração. {{ $active === 'enviar' ? 'O envio se refere' : 'A resposta se refere' }} à revisão {{ $issued->displayNumber() }} emitida, no valor de {{ $money($issued->grand_total) }}.
        </p>
    @endif
</x-filament::section>
