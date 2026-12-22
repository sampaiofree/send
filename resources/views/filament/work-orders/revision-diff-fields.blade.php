<div class="divide-y divide-gray-200 dark:divide-white/10 text-sm">
    @foreach($changes as $change)
        <div class="grid gap-2 py-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)_minmax(0,2fr)]">
            <p class="font-medium text-gray-700 dark:text-gray-200">{{ $change['field'] }}</p>
            <div class="min-w-0"><p class="text-xs text-gray-500 dark:text-gray-400">Anterior</p><p class="whitespace-pre-line wrap-anywhere">{{ $change['before'] ?? '—' }}</p></div>
            <div class="min-w-0"><p class="text-xs text-gray-500 dark:text-gray-400">Novo</p><p class="whitespace-pre-line wrap-anywhere">{{ $change['after'] ?? '—' }}</p></div>
        </div>
    @endforeach
</div>
