@if($this->cancelProposalAction->isVisible())
    <div x-data="{ editing: false }" x-on:case-editing.window="editing = $event.detail" x-bind:inert="editing" class="inert:opacity-50">
        <x-filament-actions::group :actions="[$this->cancelProposalAction]" label="Mais opções da proposta" icon="heroicon-m-ellipsis-vertical" color="gray" icon-button />
    </div>
@endif
