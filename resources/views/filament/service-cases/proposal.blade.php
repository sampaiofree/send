@php
    use App\Filament\Resources\ServiceCaseResource;
    $warning = $working->reviewWarning();
    $draft = $proposal->draftRevision;
    $editor = $edit['proposal'];
    $url = fn (string $tab) => ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'proposta', 'subaba' => $tab]);
@endphp
<section class="case-proposal w-full min-w-0" aria-label="Proposta do atendimento">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-lg font-semibold">Proposta</h2>
            @if($case->commercial_changes)
                <x-filament::badge color="gray">Em preparação</x-filament::badge>
            @else
                <x-filament::badge :color="$working->statusColor()">Revisão {{ $working->displayNumber() }} · {{ $working->statusLabel() }}</x-filament::badge>
            @endif
        </div>
        @if(! $showProposalForm && $advance?->getName() !== 'issue')
            @if($draft && $this->issueAction->isVisible())
                {{ $this->issueAction }}
            @endif
        @endif
    </div>
    @if($editor)
        <x-filament::tabs label="Proposta" class="mb-5 w-full">
            <x-filament::tabs.item tag="a" :href="$url('informacoes')" :active="$showProposalForm"
                icon="heroicon-m-pencil-square">Informações</x-filament::tabs.item>
            <x-filament::tabs.item tag="a" :href="$url('visualizar')" :active="! $showProposalForm"
                data-proposal-preview icon="heroicon-m-document-text">Visualizar</x-filament::tabs.item>
        </x-filament::tabs>
    @endif
    @if($warning && !$advance?->isDisabled())
        <div role="alert" class="mb-4 rounded-lg bg-warning-50 p-3 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-200">{{ $warning }}</div>
    @endif
    @if($showProposalForm)
        @livewire($editor, ['proposalCaseId' => $case->id, 'record' => $proposal->id], key($editor.'-proposal-'.$case->id))
    @else
        @include('filament.service-cases.proposal-sheet')
    @endif
</section>
