@php
    use App\Models\CustomerRequest;
    use App\Models\Proposal;

    $editingKey = $this->originalItem['key'] ?? null;
    $items = $editingKey !== null ? $this->form->getComponentByStatePath('items')->getItems() : [];
    $saveWithProposal = !empty($this->proposalCaseId);
    $awaitingEquipment = ($this->originalItem['new'] ?? false)
        && isset($items[$editingKey])
        && ($this->getRecord() instanceof CustomerRequest || $this->getRecord() instanceof Proposal)
        && $items[$editingKey]->getComponentByStatePath('service_id', withHidden: true)->isHidden();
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
            @if($awaitingEquipment)
                <p class="mb-4 text-sm leading-6 text-gray-700 dark:text-gray-200">
                    Escolha <strong>Por tipo</strong> para buscar um tipo de equipamento. Após a seleção, confira os serviços compatíveis.
                </p>
            @endif
            {{ $items[$editingKey] }}
        </div>
    @endif
    <x-slot name="footer">
        <div class="send-details-footer">
            <x-filament::button color="gray" x-on:click="$dispatch('close-modal')">Cancelar</x-filament::button>
            @if($editingKey !== null && $saveWithProposal)
                <p class="send-item-save-hint">Aplicar atualiza o formulário. Salve a proposta para gravar o item.</p>
                <x-filament::button wire:click="applyItemDetails" :disabled="$awaitingEquipment" wire:loading.attr="disabled">Aplicar</x-filament::button>
            @elseif($editingKey !== null)
                <x-filament::button :disabled="$awaitingEquipment" wire:click="saveCaseItem({{ \Illuminate\Support\Js::from((string) $editingKey) }})" wire:loading.attr="disabled">Salvar item</x-filament::button>
            @endif
        </div>
    </x-slot>
</x-filament::modal>
