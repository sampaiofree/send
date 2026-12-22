@php
    $editingKey = $this->originalItem['key'] ?? null;
    $items = $editingKey !== null ? $this->form->getComponentByStatePath('items')->getItems() : [];
    $saveWithProposal = !empty($this->proposalCaseId);
    $error = $saveWithProposal ? $errors->first("data.items.$editingKey.*") : $errors->first();
@endphp
<x-filament::modal id="case-item-drawer" slide-over width="2xl" sticky-header sticky-footer
    :close-by-clicking-away="false" :heading="($this->originalItem['new'] ?? false) ? 'Adicionar item' : 'Editar item'"
    :extra-modal-window-attribute-bag="new \Filament\Support\View\ComponentAttributeBag([
        'x-on:close-modal.stop' => '$wire.cancelItemDetails()',
    ])">
    @if($editingKey !== null && isset($items[$editingKey]))
        <div wire:key="drawer-{{ $editingKey }}">
            @if($error)
                <p class="mb-3 text-sm text-danger-600 dark:text-danger-300" role="alert">{{ $error }}</p>
            @endif
            {{ $items[$editingKey] }}
        </div>
    @endif
    <x-slot name="footer">
        <div class="send-details-footer">
            <x-filament::button color="gray" x-on:click="$dispatch('close-modal')">Cancelar</x-filament::button>
            @if($editingKey !== null && $saveWithProposal)
                <x-filament::button wire:click="applyItemDetails" wire:loading.attr="disabled">Aplicar</x-filament::button>
            @elseif($editingKey !== null)
                <x-filament::button wire:click="saveCaseItem({{ \Illuminate\Support\Js::from((string) $editingKey) }})" wire:loading.attr="disabled">Salvar item</x-filament::button>
            @endif
        </div>
    </x-slot>
</x-filament::modal>
