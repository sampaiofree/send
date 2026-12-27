@php
    $asset = $equipment ?? $getRecord();
    $assigned = $services[$asset->id] ?? [];
@endphp
<div class="grid max-w-64 gap-1 py-1 text-sm whitespace-normal wrap-anywhere">
    @if($assigned)
        <details>
            <summary class="cursor-pointer font-medium">{{ count($assigned) }} {{ count($assigned) === 1 ? 'serviço' : 'serviços' }}</summary>
            <ul class="mt-1 space-y-1 text-xs text-gray-600 dark:text-gray-300">
                @foreach($assigned as $name)<li>{{ $name }}</li>@endforeach
            </ul>
        </details>
    @else
        <span class="text-gray-500 dark:text-gray-400">0 serviços</span>
    @endif
</div>
