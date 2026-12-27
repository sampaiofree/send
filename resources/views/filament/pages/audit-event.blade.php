<div class="space-y-4 text-sm">
    <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div><dt class="text-gray-500 dark:text-gray-400">Categoria</dt><dd class="break-words font-medium">{{ $category }}</dd></div>
        <div><dt class="text-gray-500 dark:text-gray-400">Data e hora</dt><dd class="font-medium">{{ $event->occurred_at->setTimezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i:s') }}</dd></div>
        <div><dt class="text-gray-500 dark:text-gray-400">Responsável</dt><dd class="break-words font-medium">{{ $actorName ?? 'Sistema' }}</dd></div>
        <div><dt class="text-gray-500 dark:text-gray-400">Origem</dt><dd class="font-medium">{{ ['internal' => 'Equipe interna', 'portal' => 'Portal do cliente', 'platform' => 'Administração da plataforma', 'system' => 'Sistema'][$event->actor_type] ?? 'Sistema' }}</dd></div>
        <div><dt class="text-gray-500 dark:text-gray-400">Registro</dt><dd class="break-words font-medium">{{ $subject }}@if ($event->subject_id !== null) #{{ $event->subject_id }}@endif</dd></div>
        @if($event->customer_id)<div><dt class="text-gray-500 dark:text-gray-400">Identificador do cliente</dt><dd class="font-medium">#{{ $event->customer_id }}</dd></div>@endif
        @if ($result !== null)
            <div><dt class="text-gray-500 dark:text-gray-400">Resultado</dt><dd class="font-medium">{{ $result }}</dd></div>
        @endif
    </dl>
    @if ($changes)
        <x-filament::section heading="Alterações registradas" compact>
            <dl class="space-y-3">
                @foreach ($changes as $label => [$from, $to])
                    <div>
                        <dt class="font-medium">{{ $label }}</dt>
                        <dd class="text-gray-600 dark:text-gray-400">
                            @if ($from !== null && $to !== null)
                                <span class="sr-only">Antes</span> {{ $from }}
                                <span aria-hidden="true">→</span>
                                <span class="sr-only">Depois</span> {{ $to }}
                            @elseif ($from !== null)
                                Antes: {{ $from }}
                            @else
                                Depois: {{ $to }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </x-filament::section>
    @endif
    <x-filament::section heading="Informações técnicas" collapsible collapsed compact>
        <dl class="space-y-3">
            <div><dt class="text-gray-500 dark:text-gray-400">Código do evento</dt><dd class="break-all">{{ $event->action }}</dd></div>
            <div><dt class="text-gray-500 dark:text-gray-400">Tipo de registro</dt><dd class="break-all">{{ $event->subject_type }}</dd></div>
            <div><dt class="text-gray-500 dark:text-gray-400">Identificador do evento</dt><dd>#{{ $event->id }}</dd></div>
        </dl>
    </x-filament::section>
</div>
