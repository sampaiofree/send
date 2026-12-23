<div class="min-w-0 flex-1" data-request-editor>
    {{ $this->content }}
    <x-filament-actions::modals />
    @include('filament.components.discard-changes', ['caseAdvance' => true])
</div>
