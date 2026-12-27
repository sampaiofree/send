<div
    x-data="{
        access: null, copied: null, failed: false,
        async copy(kind) {
            this.copied = null
            this.failed = false
            try {
                const { email, password } = this.access
                const text = kind === 'password' ? password
                    : [this.$refs.login.textContent, 'E-mail: ' + email, 'Senha temporária: ' + password].join('\n')
                await navigator.clipboard.writeText(text)
                this.copied = kind
            } catch {
                this.failed = true
            }
        },
    }"
    {{-- Livewire copies dispatch payloads into wire:effects while morphing the root element. --}}
    x-on:{{ $event }}.window="
        access = { ...$event.detail }
        delete $event.detail.password
        const root = $event.target
        const effects = JSON.parse(root.getAttribute('wire:effects') || '{}')
        for (const effect of effects.dispatches || []) {
            if (effect.name === '{{ $event }}') delete effect.params.password
        }
        root.setAttribute('wire:effects', JSON.stringify(effects))
        copied = null
        failed = false
        $nextTick(() => $dispatch('open-modal', { id: '{{ $event }}' }))
    "
    x-on:modal-closed.window="if ($event.detail.id === '{{ $event }}') access = null"
    x-on:pagehide.window="access = null"
>
    <x-filament::modal :id="$event" width="md" icon="heroicon-o-key" :close-by-clicking-away="false">
        <x-slot name="heading">Primeiro acesso do {{ $recipient }}</x-slot>
        <x-slot name="description">
            Entregue os dados diretamente ao {{ $recipient }}. A senha vale por 24 horas e será exibida apenas agora.
        </x-slot>
        <template x-if="access">
            <div class="space-y-4 text-sm">
                <div>
                    <p class="text-gray-500 dark:text-gray-400">Painel da empresa</p>
                    <p class="break-all font-medium" x-ref="login">{{ rtrim(config('app.url'), '/') }}/app/login</p>
                </div>
                <div>
                    <p class="text-gray-500 dark:text-gray-400">E-mail de acesso</p>
                    <p class="break-all font-medium" x-text="access.email"></p>
                </div>
                <div>
                    <p class="text-gray-500 dark:text-gray-400">Senha temporária</p>
                    <p class="mt-1 rounded-lg bg-gray-100 p-3 font-mono text-base break-all select-all dark:bg-gray-800" x-text="access.password"></p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <x-filament::button color="gray" icon="heroicon-o-clipboard-document" x-on:click="copy('password')">
                        <span x-text="copied === 'password' ? 'Senha copiada' : 'Copiar senha'" aria-live="polite"></span>
                    </x-filament::button>
                    @if ($event === 'employee-credentials')
                        <x-filament::button color="gray" icon="heroicon-o-clipboard-document-list" x-on:click="copy('all')">
                            <span x-text="copied === 'all' ? 'Dados copiados' : 'Copiar dados de acesso'" aria-live="polite"></span>
                        </x-filament::button>
                    @endif
                </div>
                <p x-show="failed" role="alert">Selecione os dados acima e copie manualmente.</p>
                <p>Ao entrar, o {{ $recipient }} deverá escolher uma senha pessoal. Nenhum e-mail foi enviado.</p>
            </div>
        </template>
        <x-slot name="footerActions">
            <x-filament::button x-on:click="$dispatch('close-modal', { id: '{{ $event }}' })">Concluir</x-filament::button>
        </x-slot>
    </x-filament::modal>
</div>
