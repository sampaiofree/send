<div class="space-y-3">
    @forelse($events as $event)
        <article class="rounded-xl border border-gray-200 p-4 dark:border-white/10">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <x-filament::badge :color="match($event->event_type) {'approved', 'published' => 'success', 'returned', 'approval_invalidated', 'superseded' => 'warning', 'cancelled' => 'danger', default => 'info'}">
                    {{ match($event->event_type) {'submitted' => 'Enviado para conferência', 'checked' => 'Conferido', 'returned' => 'Devolvido', 'approved' => 'Aprovado', 'approval_invalidated' => 'Aprovação invalidada', 'published' => 'Publicado', 'superseded' => 'Substituído', 'cancelled' => 'Cancelado'} }}
                </x-filament::badge>
                <span class="text-xs text-gray-500 dark:text-gray-400">{{ $event->occurred_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }}</span>
            </div>
            <p class="mt-2 text-sm font-medium">{{ $event->actor->user->name }}</p>
            @if($event->reason)
                <p class="mt-2 whitespace-pre-wrap break-words text-sm">{{ $event->reason }}</p>
            @endif
            @if($event->authorization_snapshot)
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                    @if(($event->authorization_snapshot['mode'] ?? 'service') === 'profile')
                        Aprovação por perfil de acesso
                    @else
                        Aprovação por serviço · Autorização técnica registrada #{{ $event->technical_authorization_id }}
                    @endif
                </p>
            @endif
            <div class="mt-3 border-t border-gray-200 pt-2 dark:border-white/10">
                <x-filament::link :href="route('private-files.download', ['tenant' => filament()->getTenant()->slug, 'identifier' => $event->candidate->identifier])" icon="heroicon-o-document-arrow-down">PDF candidato</x-filament::link>
            </div>
        </article>
    @empty
        <p class="text-sm text-gray-500 dark:text-gray-400">Nenhum evento de conferência ou aprovação registrado.</p>
    @endforelse
</div>
