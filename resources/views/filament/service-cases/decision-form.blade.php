<div data-decision-editor x-data x-on:open-modal.window="if ($event.detail.id === 'discard-changes' && $store.sidebar.isOpenMobile) $store.sidebar.close()">
    <form novalidate wire:submit="save" class="space-y-5">
        {{ $this->form }}
        <div class="case-decision-actions send-form-actions" wire:loading.attr="inert" wire:target="save">
            <x-filament::button tag="a" color="gray" :href="\App\Filament\Resources\ServiceCaseResource::getUrl('view', ['record'=>$this->caseId, 'aba'=>'proposta', 'subaba'=>'visualizar'])">Cancelar</x-filament::button>
            <x-filament::button type="submit" wire:target="save" wire:loading.attr="disabled" icon="heroicon-o-clipboard-document-check">
                <span x-text="$wire.data.decision === 'approved' ? 'Registrar aprovação' : $wire.data.decision === 'rejected' ? 'Registrar recusa' : 'Registrar resposta'">Registrar resposta</span>
            </x-filament::button>
        </div>
    </form>
    @include('filament.components.discard-changes')
</div>
