<x-filament-panels::page>
    <x-filament::tabs label="Equipe e permissões">
        @foreach($this->tabs() as $key => $label)
            <x-filament::tabs.item :active="$this->tab === $key" wire:click="selectTab('{{ $key }}')">{{ $label }}</x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>
    {{ $this->table }}
</x-filament-panels::page>
