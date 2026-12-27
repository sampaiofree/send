<div class="space-y-2 text-sm">
    <strong>{{ $service }}</strong>
    @if($conditions)<p class="text-gray-600 dark:text-gray-300">{{ $conditions }}</p>@endif
    <p>{{ $assets->count() }} de {{ $quantity }} vinculados · Saldo disponível {{ max(0, $quantity - $assets->count()) }}</p>
    @if($progress)
        <p>Executado {{ (float) $progress['executed'] }} · Pendente {{ (float) $progress['outstanding'] }}</p>
        @if($executions->isNotEmpty())
            <details>
                <summary class="cursor-pointer">Execuções ({{ $executions->count() }})</summary>
                <div class="grid max-h-44 gap-2 overflow-y-auto py-2">
                    @foreach($executions as $item)
                        <x-filament::link :href="\App\Filament\Resources\WorkOrderResource::getUrl('execution-item', ['record' => $source, 'item' => $item])">
                            Execução #{{ $item->id }} · {{ $item->asset_snapshot['tag'] ?? $item->asset_snapshot['internal_code'] ?? '' }} · {{ $item->status->getLabel() }}
                        </x-filament::link>
                    @endforeach
                </div>
            </details>
        @endif
    @endif
    @if($assets->isNotEmpty())
        <ul class="max-h-52 divide-y divide-gray-200 overflow-y-auto rounded-lg border border-gray-200 px-3 dark:divide-white/10 dark:border-white/10">
            @foreach($assets as $asset)
                <li class="py-2 wrap-anywhere">{{ implode(' · ', array_filter($asset->only('internal_code', 'name', 'tag', 'serial_number'))) }}</li>
            @endforeach
        </ul>
    @endif
</div>
