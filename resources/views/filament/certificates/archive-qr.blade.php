@if ($qr = $this->archiveQr)
    <div wire:key="archive-qr-{{ $qr['id'] }}" class="space-y-2 text-sm" x-data="{ copying: false, copied: false, manual: false, timer: null }">
        <p class="font-medium">QR Code de verificação <span class="font-normal text-gray-500 dark:text-gray-400">· Opcional</span></p>
        <div class="flex flex-wrap items-center gap-2">
            <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-o-qr-code" download
                :href="route('certificates.archive-qr', ['tenant' => filament()->getTenant()->slug, 'reservation' => $qr['id']])"
            >Baixar QR Code</x-filament::button>
            <x-filament::button size="sm" color="gray" icon="heroicon-o-clipboard" x-bind:disabled="copying"
                x-on:click="
                    clearTimeout(timer)
                    copying = true; copied = false; manual = false
                    try {
                        await navigator.clipboard.writeText($refs.link.value)
                        copied = true
                        timer = setTimeout(() => copied = false, 4000)
                    } catch {
                        manual = true
                        $nextTick(() => $refs.link.select())
                    } finally { copying = false }
                "
            >Copiar link</x-filament::button>
            <span x-cloak x-show="copied" role="status" class="text-success-700 dark:text-success-300">Link copiado.</span>
        </div>
        <label x-cloak x-show="manual" class="block">
            Selecione e copie o link manualmente
            <input x-ref="link" readonly value="{{ $qr['url'] }}" class="mt-1 w-full rounded-lg border p-2" x-on:focus="$el.select()">
        </label>
        <p class="text-gray-600 dark:text-gray-300">
            Insira a imagem antes de assinar o PDF. Mantenha este painel aberto e a sessão ativa.
            O link só funciona após a importação. A reserva dura até {{ \App\Models\ArchiveQrReservation::HOURS }} horas.
        </p>
        @error('mountedActions.0.data.qr_reservation_id')
            <p role="alert" class="text-danger-600 dark:text-danger-300">{{ $message }}</p>
        @enderror
    </div>
@else
    <p role="alert" class="text-sm text-warning-700 dark:text-warning-300">A importação será feita sem QR Code.</p>
@endif
