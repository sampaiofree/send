@php
    use App\Filament\Resources\ServiceCaseResource;
    $warning = $working?->reviewWarning();
    $draft = $proposal?->draftRevision;
    $editor = $edit['proposal'];
    $url = fn (string $tab) => ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'proposta', 'subaba' => $tab]);
@endphp
<section class="case-proposal w-full min-w-0" aria-label="Proposta do atendimento">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-lg font-semibold">Proposta</h2>
            @if($case->commercial_changes || !$working)
                <x-filament::badge color="gray">Em preparação</x-filament::badge>
            @else
                <x-filament::badge :color="$working->statusColor()">Revisão {{ $working->displayNumber() }} · {{ $working->statusLabel() }}</x-filament::badge>
            @endif
        </div>
        @if(! $showProposalForm)
            @if($draft && $this->issueAction->isVisible())
                {{ $this->issueAction }}
            @elseif(!$proposal && $editor)
                <x-filament::button tag="a" :href="$url('informacoes')" icon="heroicon-o-document-plus">Gerar proposta</x-filament::button>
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
    @if($warning)
        <div role="alert" class="mb-4 rounded-lg bg-warning-50 p-3 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-200">{{ $warning }}</div>
    @endif
    @if($showProposalForm)
        @php($params = ['proposalCaseId' => $case->id] + ($proposal ? ['record' => $proposal->id] : []))
        @livewire($editor, $params, key($editor.'-proposal-'.$case->id))
    @else
        @if(!$proposal && !$editor && $case->isOpen() && $request && Gate::allows('update', $request))
            <p class="mb-4 text-sm">Para preparar a proposta, encaminhe a solicitação ao comercial em
                <x-filament::link :href="ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'atendimento'])">Atendimento</x-filament::link>.
            </p>
        @endif
        @include('filament.service-cases.proposal-sheet')
    @endif
</section>
