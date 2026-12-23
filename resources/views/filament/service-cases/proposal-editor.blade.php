<div class="grid min-w-0 gap-5 scroll-mt-44" data-proposal-editor id="case-proposal-form" tabindex="-1">
    @if($this instanceof \App\Filament\Resources\ProposalResource\Pages\EditCaseProposal)
        <x-filament::callout color="warning" icon="heroicon-o-document-text"
            heading="Proposta emitida" :description="$this->getSubheading()" />
    @endif
    {{ $this->content }}
    @include('filament.service-cases.item-drawer')
    <x-filament-actions::modals />
    @include('filament.components.discard-changes', ['proposalPreview' => true, 'caseAdvance' => true])
</div>
