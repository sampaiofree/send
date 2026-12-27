<div x-data="certificatePreview" data-url="{{ $previewUrl }}" data-revision="{{ $revision->workflowFingerprint() }}"
    class="proposal-view space-y-3" wire:ignore>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-semibold">Prévia do certificado</h2>
        <button type="button" x-ref="zoom" x-show="ready" data-sheet-zoom aria-pressed="false"
            class="min-h-11 cursor-pointer rounded-lg border border-gray-300 bg-white px-3 text-sm font-medium text-primary-700 hover:bg-primary-50 dark:border-white/20 dark:bg-gray-900 dark:text-primary-300 dark:hover:bg-gray-800">Ampliar</button>
    </div>
    <p x-show="!ready && !failed" role="status" class="flex items-center gap-2 text-sm">
        <x-filament::loading-indicator class="size-5"/>Preparando a prévia…
    </p>
    <div x-show="failed" role="alert">
        <x-filament::callout color="danger" heading="Não foi possível exibir a prévia"
            description="Tente novamente. Se a revisão mudou, recarregue a página.">
            <x-slot name="footer">
                <x-filament::button type="button" color="gray" data-certificate-retry x-on:click="load()">Tentar novamente</x-filament::button>
            </x-slot>
        </x-filament::callout>
    </div>
    <div class="proposal-scroll" tabindex="0" aria-label="Folhas do certificado" x-bind:class="{ 'invisible h-0': !ready }">
        <div class="overflow-clip"><div x-ref="sheets" class="proposal-sheets" data-certificate-sheets></div></div>
    </div>
</div>

@assets
<script>
    {!! file_get_contents(resource_path('js/sheet-zoom.js')) !!}
    {!! file_get_contents(resource_path('js/certificate-preview.js')) !!}
</script>
@endassets
