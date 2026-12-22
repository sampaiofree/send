<x-filament-panels::page>
    <div class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
        <x-filament::icon icon="heroicon-o-information-circle" class="size-5 text-primary-600 dark:text-primary-300" />
        Ambiente de homologação visual. As alterações são temporárias e não são gravadas no banco.
    </div>

    {{ $this->table }}
</x-filament-panels::page>
