<x-filament::modal :id="$detailsModal" heading="Detalhes do item" width="xl" sticky-header sticky-footer teleport="body">
    <div class="space-y-5" data-item-details-content>
        <p class="font-medium wrap-anywhere" x-text="itemDetails.title"></p>
        <template x-for="(fields, heading) in itemDetails.groups" :key="heading">
            <section class="border-t border-gray-200 pt-4 dark:border-gray-700">
                <h3 class="mb-3 text-sm font-semibold" x-text="heading"></h3>
                <dl class="grid gap-3 text-sm" :class="heading === 'Instruções técnicas' ? 'grid-cols-1' : 'sm:grid-cols-2'">
                    <template x-for="(value, label) in fields" :key="label">
                        <div class="min-w-0">
                            <dt class="text-gray-600 dark:text-gray-400" x-text="label"></dt>
                            <dd class="whitespace-pre-wrap wrap-anywhere" x-text="value"></dd>
                        </div>
                    </template>
                </dl>
            </section>
        </template>
    </div>
    <x-slot name="footerActions">
        <x-filament::button color="gray" x-on:click="close()">Fechar</x-filament::button>
    </x-slot>
</x-filament::modal>
