<span class="proposal-condition-heading flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
    <span>{{ $title }}</span>
    <span
        data-condition-status
        aria-live="polite"
        x-data="{
            fields: @js($fields),
            normalize(value) { return (value ?? '').trim().replace(/\r\n?/g, '\n') },
            get status() {
                const values = this.fields.map(field => this.normalize($wire.data[field]))
                @if($required)
                    if (!values[0]) return 'missing'
                    return values[0] === this.normalize(@js($pattern)) ? 'standard' : 'custom'
                @else
                    return values.some(Boolean) ? 'filled' : 'optional'
                @endif
            }
        }"
    >
        @if($required)
            <x-filament::badge x-cloak x-show="status === 'missing'" color="warning">Preenchimento obrigatório</x-filament::badge>
            <x-filament::badge x-cloak x-show="status === 'standard'" color="info">Padrão da empresa</x-filament::badge>
            <x-filament::badge x-cloak x-show="status === 'custom'" color="success">Personalizado</x-filament::badge>
        @else
            <x-filament::badge x-cloak x-show="status === 'optional'" color="gray">Opcional</x-filament::badge>
            <x-filament::badge x-cloak x-show="status === 'filled'" color="success">Preenchido</x-filament::badge>
        @endif
    </span>
</span>
