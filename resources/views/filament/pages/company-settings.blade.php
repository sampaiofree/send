<x-filament-panels::page>
    @include('filament.components.settings-callout', ['key' => 'company'])
    <form novalidate wire:submit="save" class="space-y-5">
        {{ $this->form }}
        <div class="send-form-actions flex flex-wrap items-center gap-3">
            <x-filament::button type="submit" wire:target="save">Salvar configurações</x-filament::button>
            <x-filament::button tag="a" color="gray" :href="\App\Filament\Pages\Overview::getUrl()">Cancelar</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>

@script
<script>
    {!! file_get_contents(resource_path('js/company-masks.js')) !!}
    setupCompanyMasks($wire, @js(\App\Services\Company\LocationCatalog::stateNames()), @js(\App\Services\Company\BrazilianMasks::registrations()))

    $wire.on('company-logo-updated', ({ preview }) => {
        if (!preview?.startsWith('data:image/png;base64,')) return

        document.querySelectorAll('.send-active-context img, .fi-tenant-menu-trigger .fi-tenant-avatar')
            .forEach(image => image.src = preview)
    })
</script>
@endscript
