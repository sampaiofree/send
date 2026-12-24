@php
    use App\Models\CustomerRequest;
    use App\Models\Proposal;

    $editingKey = $this->originalItem['key'] ?? null;
    $items = $editingKey !== null ? $this->form->getComponentByStatePath('items')->getItems() : [];
    $awaitingEquipment = ($this->originalItem['new'] ?? false)
        && isset($items[$editingKey])
        && ($this->getRecord() instanceof CustomerRequest || $this->getRecord() instanceof Proposal)
        && $items[$editingKey]->getComponentByStatePath('service_id', withHidden: true)->isHidden();
@endphp
<x-filament::modal id="case-item-drawer" slide-over width="2xl" sticky-header sticky-footer
    :close-by-clicking-away="false" :heading="($this->originalItem['new'] ?? false) ? 'Adicionar item' : 'Editar item'"
    :extra-modal-window-attribute-bag="new \Filament\Support\View\ComponentAttributeBag([
        'x-on:close-modal.stop' => '$wire.cancelItemDetails()',
    ])">
    @if($editingKey !== null && isset($items[$editingKey]))
        <div wire:key="drawer-{{ $editingKey }}">
            @if($awaitingEquipment)
                <p class="mb-4 text-sm leading-6 text-gray-700 dark:text-gray-200">
                    Escolha <strong>Por tipo</strong> para buscar um tipo de equipamento. Após a seleção, confira os serviços compatíveis.
                </p>
            @endif
            {{ $items[$editingKey] }}
        </div>
    @endif
    <x-slot name="footer">
        <div @class(['send-details-footer', 'has-proposal-return' => !empty($this->returnToProposal)])>
            <x-filament::button color="gray" x-on:click="$dispatch('close-modal')">Cancelar</x-filament::button>
            @if($editingKey !== null)
                <x-filament::button :color="!empty($this->returnToProposal) ? 'gray' : 'primary'" :disabled="$awaitingEquipment"
                    wire:click="saveCaseItem({{ \Illuminate\Support\Js::from((string) $editingKey) }})" wire:loading.attr="disabled">Salvar item</x-filament::button>
                @if(!empty($this->returnToProposal))
                    <x-filament::button :disabled="$awaitingEquipment" wire:click="saveCaseItem({{ \Illuminate\Support\Js::from((string) $editingKey) }}, true)"
                        wire:loading.attr="disabled">Salvar e voltar à proposta</x-filament::button>
                @endif
            @endif
        </div>
    </x-slot>
</x-filament::modal>
