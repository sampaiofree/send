<div class="space-y-1">
    <div>{{ $record->document_type->getLabel() }}</div>
    <div class="md:hidden">
        <div class="font-medium text-gray-800 dark:text-gray-200">{{ $preview }}</div>
        <div>{{ $record->reset_annually ? 'Prévia · Reinício anual' : 'Prévia · Contínua' }}</div>
    </div>
</div>
