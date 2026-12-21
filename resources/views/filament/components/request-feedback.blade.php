{{-- Display transport failures locally, even when Livewire cannot reach the server. --}}
<div
    x-data="{ message: '' }"
    x-on:send-request-error.window="message = $event.detail.message"
    x-show="message"
    x-cloak
    class="fixed inset-x-4 top-4 z-[60] flex justify-end pointer-events-none"
>
    <x-filament::callout
        color="danger"
        icon="heroicon-o-x-circle"
        heading="Não foi possível concluir"
        role="alert"
        class="pointer-events-auto w-full max-w-sm shadow-lg"
        x-on:keydown.escape.stop="message = ''"
    >
        <x-slot name="description"><span x-text="message"></span></x-slot>
        <x-slot name="controls">
            <x-filament::icon-button color="gray" icon="heroicon-m-x-mark" label="Fechar" x-on:click="message = ''" />
        </x-slot>
    </x-filament::callout>
</div>

<script>
    (() => {
        const register = () => {
            Livewire.interceptRequest(({ onError, onFailure, onDump }) => {
                const notify = (message) => window.dispatchEvent(new CustomEvent('send-request-error', {
                    detail: { message },
                }));

                onError(({ response, preventDefault }) => {
                    preventDefault();
                    if (response.status === 419 || response.status === 401) {
                        notify('Sua sessão expirou. Preserve os dados preenchidos e atualize a página.');
                    } else if (response.status === 403 || response.status === 404) {
                        notify('O acesso a esta operação não está disponível. Verifique a sessão e as permissões.');
                    } else if (response.status === 409) {
                        notify('O modo de atuação mudou. Atualize a página antes de continuar. A ação não foi repetida.');
                    } else if (response.status === 429) {
                        notify('Muitas tentativas. Aguarde alguns instantes e tente novamente.');
                    } else {
                        notify('Verifique a operação antes de tentar novamente. Os dados preenchidos continuam nesta página.');
                    }
                });

                onFailure(() => notify('Verifique a conexão e o resultado da operação antes de tentar novamente.'));

                onDump(({ preventDefault }) => {
                    preventDefault();
                    notify('Não foi possível obter a resposta da operação.');
                });
            });
        };

        if (window.Livewire?.interceptRequest) {
            register();
        } else {
            document.addEventListener('livewire:init', register, { once: true });
        }
    })();
</script>
