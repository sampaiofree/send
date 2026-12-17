<x-filament-panels::page>
    <form novalidate wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <div class="flex flex-wrap items-center gap-3">
            <x-filament::button type="submit" wire:target="save">Salvar amostra</x-filament::button>
            <x-filament::button tag="a" color="gray" :href="\App\Filament\Pages\Preview\ComponentList::canAccess() ? \App\Filament\Pages\Preview\ComponentList::getUrl() : \App\Filament\Pages\Overview::getUrl()">Cancelar</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
