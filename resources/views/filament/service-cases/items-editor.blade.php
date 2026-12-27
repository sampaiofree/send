<div class="case-items-editor" x-on:case-equipment-changed.window="$wire.$refresh()">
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

    @if(!empty($this->returnToProposal))
        <div class="mt-4 flex justify-end">
            <x-filament::button tag="a" :href="$this->proposalTabUrl()" icon="heroicon-o-arrow-left" color="gray">Voltar à proposta</x-filament::button>
        </div>
    @endif
    @include('filament.service-cases.item-drawer')
    <x-filament-actions::modals />
    @include('filament.components.discard-changes', ['caseAdvance' => true])
</div>
