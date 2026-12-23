<div class="case-items-editor">
    @if($this instanceof \App\Filament\Resources\ProposalResource\Pages\EditCaseProposal && ! $this->editingCase()?->commercial_changes)
        <div class="mb-4">
            <x-filament::callout color="warning" icon="heroicon-o-document-text"
                heading="Proposta emitida"
                description="Alterar preços ou itens exige revisão da proposta. Antes de salvar, você poderá conferir os documentos afetados." />
        </div>
    @endif
    @include('filament.service-cases.items-table', [
        'editable' => true, 'editor' => $this, 'source' => $this->getRecord(), 'customer' => $this->getRecord()->customer,
    ])

    @include('filament.service-cases.item-drawer')
    <x-filament-actions::modals />
    @include('filament.components.discard-changes', ['caseAdvance' => true])
</div>
