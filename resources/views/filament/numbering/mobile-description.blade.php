<div class="space-y-1">
    <div>{{ match ($record->issuance_scope) { null => 'Sem vínculo de emissão', \App\Enums\IssuanceScope::Shared => 'Padrão', default => $record->issuance_scope->label() } }}{{ $record->issuance_paused ? ' · Fora de uso' : '' }}</div>
    <div class="md:hidden">
        <div class="font-medium text-gray-800 dark:text-gray-200">{{ $preview }}</div>
        <div>{{ $record->reset_annually ? 'Prévia · Reinício anual' : 'Prévia · Contínua' }}</div>
    </div>
</div>
