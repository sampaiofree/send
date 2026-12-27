@php
    $asset = $equipment ?? $getRecord();
    $assigned = $services[$asset->id] ?? [];
@endphp
<div class="send-equipment-links">
    @if($assigned)
        <details>
            <summary>
                {{ count($assigned) }} {{ count($assigned) === 1 ? 'serviço' : 'serviços' }}
                <x-filament::icon icon="heroicon-m-chevron-down" class="size-4 shrink-0" aria-hidden="true" />
            </summary>
            <ul class="mt-1 space-y-1 text-xs text-gray-600 dark:text-gray-300">
                @foreach($assigned as $name)<li>{{ $name }}</li>@endforeach
            </ul>
        </details>
    @else
        <span class="text-gray-500 dark:text-gray-400">0 serviços</span>
    @endif
</div>
