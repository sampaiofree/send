<div data-decision-editor x-data x-on:open-modal.window="if ($event.detail.id === 'discard-changes' && $store.sidebar.isOpenMobile) $store.sidebar.close()">
    <form novalidate wire:submit="save" class="space-y-5">
        {{ $this->form }}
        <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-4 dark:border-white/10">
            <x-filament::button tag="a" color="gray" :href="\App\Filament\Resources\ServiceCaseResource::getUrl('view', ['record'=>$this->caseId, 'aba'=>'proposta', 'subaba'=>'visualizar'])">Cancelar</x-filament::button>
            <x-filament::button type="submit" wire:target="save" wire:loading.attr="disabled">Registrar resposta</x-filament::button>
        </div>
    </form>
    @include('filament.components.discard-changes')
</div>
