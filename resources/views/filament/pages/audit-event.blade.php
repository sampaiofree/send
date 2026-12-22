<div class="space-y-4 text-sm">
    <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div><dt class="text-gray-500 dark:text-gray-400">Evento</dt><dd class="break-words font-medium">{{ $event->action }}</dd></div>
        <div><dt class="text-gray-500 dark:text-gray-400">Data e hora</dt><dd class="font-medium">{{ $event->occurred_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i:s') }}</dd></div>
        <div><dt class="text-gray-500 dark:text-gray-400">Responsável</dt><dd class="break-words font-medium">{{ $actorName ?? 'Sistema' }}</dd></div>
        <div><dt class="text-gray-500 dark:text-gray-400">Origem</dt><dd class="font-medium">{{ ['internal' => 'Equipe interna', 'portal' => 'Portal do cliente', 'platform' => 'Administração da plataforma', 'system' => 'Sistema'][$event->actor_type] ?? 'Sistema' }}</dd></div>
        <div><dt class="text-gray-500 dark:text-gray-400">Entidade</dt><dd class="break-words font-medium">{{ $event->subject_type }} #{{ $event->subject_id }}</dd></div>
        @if($event->customer_id)<div><dt class="text-gray-500 dark:text-gray-400">Identificador do cliente</dt><dd class="font-medium">#{{ $event->customer_id }}</dd></div>@endif
    </dl>
    @php($fields = array_intersect(['status', 'operational_status', 'classification', 'revision_no', 'active', 'blocking_status', 'impact'], array_unique(array_merge(array_keys($event->before_data ?? []), array_keys($event->after_data ?? [])))))
    @if($fields !== [])
        <x-filament::section heading="Alterações registradas">
            <dl class="space-y-3">
                @foreach($fields as $field)
                    @php($before = $event->before_data[$field] ?? null)
                    @php($after = $event->after_data[$field] ?? null)
                    @if($before !== $after && (is_scalar($before) || $before === null) && (is_scalar($after) || $after === null))
                        <div><dt class="font-medium">{{ ['status' => 'Situação', 'operational_status' => 'Situação operacional', 'classification' => 'Classificação', 'revision_no' => 'Revisão', 'active' => 'Ativo', 'blocking_status' => 'Impedimento', 'impact' => 'Impacto'][$field] }}</dt><dd class="text-gray-600 dark:text-gray-400">{{ is_bool($before) ? ($before ? 'Sim' : 'Não') : ($before ?? '—') }} → {{ is_bool($after) ? ($after ? 'Sim' : 'Não') : ($after ?? '—') }}</dd></div>
                    @endif
                @endforeach
            </dl>
        </x-filament::section>
    @endif
</div>
