<div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
    <div class="min-w-0 space-y-2 text-sm">
        @if($activeLink)
            <div class="flex flex-wrap items-center gap-2">
                <x-filament::badge :color="$customer->active && !$activeLink->user->disabled_at ? 'success' : 'warning'">{{ $customer->active && !$activeLink->user->disabled_at ? 'Acesso ativo' : 'Acesso suspenso' }}</x-filament::badge>
                <span class="font-medium">{{ $activeLink->user->name }}</span>
            </div>
            <p class="break-words text-gray-500 dark:text-gray-400">{{ $activeLink->user->email }}</p>
            <p>O usuário está vinculado aos certificados publicados deste cliente.</p>
        @elseif($pendingInvite)
            <x-filament::badge color="warning">Convite pendente</x-filament::badge>
            <p class="font-medium">{{ $pendingInvite->recipient_name }} · {{ $pendingInvite->recipient_email }}</p>
            <p class="text-gray-500 dark:text-gray-400">Válido até {{ $pendingInvite->expires_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}.</p>
        @else
            <x-filament::badge color="gray">{{ $hasHistory ? 'Acesso desativado' : 'Sem acesso' }}</x-filament::badge>
            <p class="text-gray-500 dark:text-gray-400">{{ $customer->active ? 'Convide um usuário para acessar os certificados publicados deste cliente.' : 'Ative o cadastro do cliente para gerar um convite.' }}</p>
        @endif
        <x-filament::link :href="route('portal.login', ['tenant' => filament()->getTenant()->slug])" target="_blank" icon="heroicon-o-arrow-top-right-on-square">Abrir portal do cliente</x-filament::link>
    </div>
    <div class="flex shrink-0 flex-wrap items-center gap-2">
        @if($activeLink)
            <x-filament::button color="gray" icon="heroicon-o-lock-closed" wire:click="mountAction('portalDisable', { link: {{ $activeLink->id }}, version: {{ $activeLink->access_version }} })">Desativar acesso</x-filament::button>
        @elseif($customer->active)
            <x-filament::button icon="heroicon-o-envelope" wire:click="mountAction('portalInvite')">{{ $pendingInvite ? 'Gerar novo convite' : 'Gerar convite' }}</x-filament::button>
        @endif
        @if($pendingInvite)
            <x-filament::button color="gray" wire:click="mountAction('portalRevoke', { invite: {{ $pendingInvite->id }} })">Cancelar convite</x-filament::button>
        @endif
    </div>
</div>
