<section class="case-proposal w-full min-w-0" aria-label="Visualizar proposta" data-proposal-view="visualizar">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-lg font-semibold">Proposta</h2>
            @if($case->commercial_changes)
                <x-filament::badge color="gray">Em preparação</x-filament::badge>
            @else
                <x-filament::badge :color="$working->statusColor()">Revisão {{ $working->displayNumber() }} · {{ $working->statusLabel() }}</x-filament::badge>
            @endif
        </div>
        @if($proposal->draftRevision && $advance?->getName() !== 'issue' && $this->issueAction->isVisible())
            @if($this->issueAction->isDisabled())
                <p role="status" class="text-sm text-gray-700 dark:text-gray-200">{{ $this->issueAction->getTooltip() }}</p>
            @endif
            {{ $this->issueAction }}
        @endif
    </div>
    @if(filled($workingData['reviewer_name'] ?? null))
        <p class="mb-4 text-sm wrap-anywhere">Análise crítica por {{ $workingData['reviewer_name'] }}</p>
    @endif
    @include('filament.service-cases.proposal-sheet')
</section>
