<dl class="grid gap-x-4 gap-y-3 text-sm sm:grid-cols-2">
    <div>
        <dt class="text-xs text-gray-500 dark:text-gray-400">Data prevista</dt>
        <dd class="font-medium">{{ isset($definition['next_due_date']) ? \Carbon\CarbonImmutable::parse($definition['next_due_date'])->format('d/m/Y') : 'Não definida' }}</dd>
    </div>
    @if(($showReferenceDate ?? true) && isset($definition['performed_on']))
        <div><dt class="text-xs text-gray-500 dark:text-gray-400">Data real de referência</dt><dd>{{ \Carbon\CarbonImmutable::parse($definition['performed_on'])->format('d/m/Y') }}</dd></div>
    @endif
    @if(isset($definition['source']))
        <div><dt class="text-xs text-gray-500 dark:text-gray-400">Origem</dt><dd>{{ \App\Services\Interventions\NextIntervention::SOURCES[$definition['source']] }}</dd></div>
    @endif
    @if(isset($definition['recurrence_value']))
        <div><dt class="text-xs text-gray-500 dark:text-gray-400">Periodicidade</dt><dd>{{ $definition['recurrence_value'] }} {{ mb_strtolower(\App\Services\Interventions\NextIntervention::UNITS[$definition['recurrence_unit']]) }}</dd></div>
    @endif
    @if(isset($definition['notes']))
        <div class="sm:col-span-2"><dt class="text-xs text-gray-500 dark:text-gray-400">Observações</dt><dd class="whitespace-pre-line break-words">{{ $definition['notes'] }}</dd></div>
    @endif
</dl>
