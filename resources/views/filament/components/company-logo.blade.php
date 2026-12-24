@php
    $logo = $this->currentLogo;
    $preview = $logo ? \App\Filament\Support\CompanyLogoPreview::image($logo) : null;
@endphp
<div class="flex flex-col items-start gap-4 border-b border-gray-200 pb-5 sm:flex-row sm:items-center sm:gap-6 dark:border-white/10" data-company-logo>
    <div @class([
        'flex h-[100px] w-[180px] max-w-full shrink-0 items-center justify-center rounded-lg border p-3',
        'border-gray-200 bg-white dark:border-white/10' => $preview,
        'border-dashed border-gray-300 bg-gray-50 dark:border-white/20 dark:bg-white/5' => ! $preview,
    ])>
        @if($preview)
            <img src="{{ $preview }}" alt="Logotipo de {{ filament()->getTenant()->getFilamentName() }}" class="h-full w-full object-contain" />
        @else
            <x-filament::icon icon="heroicon-o-photo" class="size-8 text-gray-400" />
        @endif
    </div>
    <div class="min-w-0 space-y-2">
        <div>
            <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Logotipo da empresa</h3>
            <p class="text-sm text-gray-600 dark:text-gray-400">Usado em propostas e ordens de serviço.</p>
        </div>
        @if($logo && ! $preview)
            <p class="text-sm text-danger-600 dark:text-danger-400" role="alert">Não foi possível exibir o logotipo. Tente novamente ou envie outra imagem.</p>
        @endif
        <div class="flex flex-wrap items-center gap-2">
            {{ $this->logoAction }}
            @if($preview && $this->downloadLogoAction->isVisible())
                {{ $this->downloadLogoAction }}
            @endif
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400">PNG ou JPEG de até 2 MB.</p>
    </div>
</div>
