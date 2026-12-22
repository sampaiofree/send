<div class="grid min-w-0 gap-5" data-proposal-editor>
    @if($this instanceof \App\Filament\Resources\ProposalResource\Pages\CreateProposal)
        <p class="text-sm text-gray-600 dark:text-gray-300">Ao salvar o rascunho, a solicitação será convertida em proposta. A emissão é feita na aba Visualizar.</p>
    @elseif($this instanceof \App\Filament\Resources\ProposalResource\Pages\EditCaseProposal)
        <x-filament::callout color="warning" icon="heroicon-o-document-text"
            heading="Proposta emitida" :description="$this->getSubheading()" />
    @endif
    {{ $this->content }}
    @include('filament.service-cases.item-drawer')
    <x-filament-actions::modals />
    @include('filament.components.discard-changes', ['proposalPreview' => true])
</div>
