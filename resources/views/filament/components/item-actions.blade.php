<x-filament::dropdown placement="bottom-end" teleport shift wire:key="item-actions-{{ $key }}">
    <x-slot name="trigger">
        <x-filament::button size="sm" :color="$detailErrors ? 'danger' : 'gray'"
            :icon="$detailErrors ? 'heroicon-o-exclamation-circle' : 'heroicon-m-chevron-down'" icon-position="after"
            :class="$hasDetails ? 'send-details has-values' : 'send-details'"
            data-item-actions aria-label="Ações do item {{ $number }}{{ $detailErrors ? ' com erros' : ($hasDetails ? ' preenchido' : '') }}"
            wire:loading.attr="disabled">Ações</x-filament::button>
    </x-slot>
    <x-filament::dropdown.list>
        <x-filament::dropdown.list.item icon="heroicon-o-pencil-square" data-edit-item aria-label="Editar item {{ $number }}"
            wire:click="openItemDetails({{ \Illuminate\Support\Js::from((string) $key) }})" wire:loading.attr="disabled">
            Editar
        </x-filament::dropdown.list.item>
        @if($counter['action'] ?? null)
            <x-filament::dropdown.list.item :icon="$counter['action'] === 'viewEquipment' ? 'heroicon-o-eye' : 'heroicon-o-link'"
                data-equipment-counter aria-label="{{ $counter['title'] }} do item {{ $number }} · {{ $counter['label'] }}"
                wire:click="$parent.mountAction('{{ $counter['action'] }}', {line: {{ $counter['line'] }}, document: '{{ $counter['document'] }}'})">
                {{ $counter['title'] }}
            </x-filament::dropdown.list.item>
        @endif
    </x-filament::dropdown.list>
    @isset($moveItemId)
        <x-filament::dropdown.list>
            @unless($loop->first)
                <x-filament::dropdown.list.item icon="heroicon-o-arrow-up" data-move-item="up"
                    aria-label="Mover item {{ $number }} para cima"
                    wire:click="moveCaseItem({{ $moveItemId }}, 'up')" wire:loading.attr="disabled">
                    Mover para cima
                </x-filament::dropdown.list.item>
            @endunless
            @unless($loop->last)
                <x-filament::dropdown.list.item icon="heroicon-o-arrow-down" data-move-item="down"
                    aria-label="Mover item {{ $number }} para baixo"
                    wire:click="moveCaseItem({{ $moveItemId }}, 'down')" wire:loading.attr="disabled">
                    Mover para baixo
                </x-filament::dropdown.list.item>
            @endunless
        </x-filament::dropdown.list>
    @endisset
    @if($remove?->isVisible())
        <x-filament::dropdown.list>
            {{ $remove->grouped()->label('Excluir') }}
        </x-filament::dropdown.list>
    @endif
</x-filament::dropdown>
