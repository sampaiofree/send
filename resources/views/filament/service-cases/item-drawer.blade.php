@php
    $editingKey = $this->originalItem['key'] ?? null;
    $items = $editingKey !== null ? $this->form->getComponentByStatePath('items')->getItems() : [];
@endphp
<x-filament::modal id="case-item-drawer" slide-over width="2xl" sticky-header sticky-footer
    :close-by-clicking-away="false" :heading="($this->originalItem['new'] ?? false) ? 'Adicionar serviço' : 'Editar item'"
    :extra-modal-window-attribute-bag="new \Filament\Support\View\ComponentAttributeBag([
        'x-on:close-modal.stop' => '$wire.cancelItemDetails()',
    ])">
    @if($editingKey !== null && isset($items[$editingKey]))
        <div wire:key="drawer-{{ $editingKey }}">
            {{ $items[$editingKey] }}
        </div>
    @endif
    <x-slot name="footer">
        <div @class(['send-details-footer', 'has-proposal-return' => !empty($this->returnToProposal)])>
            <x-filament::button color="gray" x-on:click="$dispatch('close-modal')">Cancelar</x-filament::button>
            @if($editingKey !== null)
                <x-filament::button :color="!empty($this->returnToProposal) ? 'gray' : 'primary'"
                    wire:click="saveCaseItem({{ \Illuminate\Support\Js::from((string) $editingKey) }})" wire:loading.attr="disabled">Salvar item</x-filament::button>
                @if(!empty($this->returnToProposal))
                    <x-filament::button wire:click="saveCaseItem({{ \Illuminate\Support\Js::from((string) $editingKey) }}, true)"
                        wire:loading.attr="disabled">Salvar e voltar à proposta</x-filament::button>
                @endif
            @endif
        </div>
    </x-slot>
</x-filament::modal>
