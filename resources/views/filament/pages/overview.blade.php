<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Bem-vindo, {{ filament()->auth()->user()->name }}.</x-slot>
        <x-slot name="description">A base de acesso está disponível. Os módulos operacionais serão habilitados conforme sua implementação e suas permissões.</x-slot>

        @if (\App\Filament\Pages\Preview\ComponentList::canAccess())
            <x-filament::button :href="\App\Filament\Pages\Preview\ComponentList::getUrl()" tag="a" icon="heroicon-o-arrow-right" icon-position="after">
                Abrir demonstração visual
            </x-filament::button>
        @endif
    </x-filament::section>
</x-filament-panels::page>
