<div class="space-y-2 text-sm">
    <p>{{ $customer->active ? 'Em Contatos, abra o menu da pessoa para revisar permissões, enviar acesso ao portal ou bloquear o acesso.' : 'Ative o cliente para enviar o acesso ao portal.' }}</p>
    <p>Todos começam com acesso restrito, inclusive o contato principal. A troca de e-mail preserva as autorizações. Para ativar o acesso ou confirmar um novo endereço, envie o convite por e-mail. O WhatsApp envia o link de entrada.</p>
    <div class="flex flex-wrap gap-x-5 gap-y-2">
        <x-filament::link :href="$contactsUrl" icon="heroicon-o-users">Ir para contatos</x-filament::link>
        <x-filament::link :href="route('portal.login', ['tenant' => filament()->getTenant()->slug])" target="_blank" icon="heroicon-o-arrow-top-right-on-square">Abrir portal do cliente</x-filament::link>
    </div>
</div>
