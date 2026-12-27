@isset($error)
    <p class="text-sm text-danger-600 dark:text-danger-300" role="alert">{{ $error }}</p>
@else
    <div class="min-w-0 space-y-3 text-sm" data-email-preview
         x-data="{ mobile: window.innerWidth < 640, available: 640, get scale() { return this.mobile ? 1 : Math.min(1, this.available / 640) } }">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="font-semibold">Prévia do e-mail</h3>
            <div role="group" aria-label="Tamanho da prévia" class="flex gap-1">
                <x-filament::button type="button" size="sm" color="gray" icon="heroicon-o-computer-desktop"
                    x-on:click="mobile = false" x-bind:aria-pressed="!mobile"
                    class="aria-pressed:bg-[#203b56]! aria-pressed:text-white! aria-pressed:[&_.fi-icon]:text-white!">Computador</x-filament::button>
                <x-filament::button type="button" size="sm" color="gray" icon="heroicon-o-device-phone-mobile"
                    x-on:click="mobile = true" x-bind:aria-pressed="mobile"
                    class="aria-pressed:bg-[#203b56]! aria-pressed:text-white! aria-pressed:[&_.fi-icon]:text-white!">Celular</x-filament::button>
            </div>
        </div>
        <p class="break-words"><span class="text-gray-600 dark:text-gray-300">Assunto</span> · <strong>{{ $preview['subject'] }}</strong></p>
        <div class="mx-auto overflow-hidden rounded-xl border border-gray-200 bg-gray-50 dark:border-white/10"
             style="height: min(60dvh, 54rem)" x-resize="available = Math.max(1, $width)"
             x-bind:style="{ maxWidth: mobile ? '390px' : '100%' }">
            <iframe sandbox title="E-mail com dados fictícios" srcdoc="{{ $preview['html'] }}" referrerpolicy="no-referrer"
                class="block origin-top-left border-0" style="max-width: none"
                x-bind:style="{ width: (100 / scale) + '%', height: (100 / scale) + '%', transform: 'scale(' + scale + ')' }"></iframe>
        </div>
        <p class="text-xs text-gray-600 dark:text-gray-300">Os botões ficam inativos na prévia e no e-mail de teste.</p>
    </div>
@endisset
