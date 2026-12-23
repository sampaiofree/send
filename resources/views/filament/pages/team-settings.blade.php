<x-filament-panels::page>
    <x-filament::tabs label="Equipe e permissões" class="flex-wrap">
        @foreach($this->tabs() as $key => $label)
            <x-filament::tabs.item :active="$this->tab === $key" wire:click="selectTab('{{ $key }}')">{{ $label }}</x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>
    @if($this->tab === 'technical')
        <p class="text-sm text-gray-600 dark:text-gray-300">Confira o serviço, a classificação, a vigência e eventuais revogações. O papel do profissional por si só não autoriza uma aprovação técnica.</p>
    @endif
    <div wire:key="team-table-{{ $this->tab }}" class="min-w-0">
        <p class="send-scroll-hint">Deslize a tabela para ver as demais colunas e ações.</p>
        {{ $this->table }}
    </div>
</x-filament-panels::page>
