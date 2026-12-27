<div class="min-w-0 flex-1" data-request-editor>
    <x-filament::modal id="case-request-drawer" slide-over width="2xl" sticky-header sticky-footer
        heading="Informações do atendimento" :close-by-clicking-away="false"
        x-init="open()" wire:submit.prevent="save"
        :extra-modal-window-attribute-bag="new \Filament\Support\View\ComponentAttributeBag([
            'x-on:close-modal.stop' => '$refs.cancelRequest.click()',
        ])">
        @if($this instanceof \App\Filament\Resources\ProposalResource\Pages\EditCaseProposal)
            <x-filament::callout color="warning" icon="heroicon-o-document-text"
                heading="Proposta emitida" :description="$this->getSubheading()" />
        @endif

        {{ $this->form }}

        <x-slot name="footer">
            <div class="send-details-footer" wire:loading.attr="inert" wire:target="save">
                <x-filament::button tag="a" color="gray" x-ref="cancelRequest"
                    :href="!empty($this->returnToProposal) ? $this->proposalTabUrl() : \App\Filament\Resources\ServiceCaseResource::forSource($this->getRecord())">
                    Cancelar
                </x-filament::button>
                {{ $this->content->getComponent('form-actions') }}
            </div>
        </x-slot>
    </x-filament::modal>
    <x-filament-actions::modals />
    @include('filament.components.discard-changes', ['caseAdvance' => true])
</div>
