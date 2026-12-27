<x-filament-panels::page>
    @include('filament.components.settings-callout', ['key' => 'proposal'])
    <form novalidate wire:submit="save" class="space-y-5">
        {{ $this->form }}
        <div class="send-form-actions flex flex-wrap items-center gap-3">
            <x-filament::button type="submit" wire:target="save">Salvar padrões</x-filament::button>
            <x-filament::button tag="a" color="gray" :href="\App\Filament\Pages\Overview::getUrl()">Cancelar</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
