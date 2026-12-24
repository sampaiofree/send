<x-filament::link tag="button" type="button" size="sm" class="shrink-0 max-sm:min-h-11"
    :aria-label="'Ver detalhes do item '.$detailsNumber" aria-haspopup="dialog" :aria-controls="$detailsModal"
    :data-item-details="json_encode(['title' => 'Item '.$detailsNumber, 'groups' => $detailsGroups], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)"
    x-on:click="itemDetails = JSON.parse($el.dataset.itemDetails); $dispatch('open-modal', { id: $el.getAttribute('aria-controls') })">
    Ver detalhes
</x-filament::link>
