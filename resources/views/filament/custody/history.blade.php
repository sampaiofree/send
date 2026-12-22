<div class="space-y-4">
    @foreach ($events as $event)
        <div class="border-b border-gray-200 pb-3 last:border-b-0 dark:border-white/10">
            <div class="flex flex-wrap items-center gap-2">
                <x-filament::badge :color="$event->event_type->getColor()">{{ $event->event_type->getLabel() }}</x-filament::badge>
                <span class="text-sm font-medium">{{ $event->occurred_at->setTimezone($timezone)->format('d/m/Y H:i') }}</span>
            </div>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Registrado por {{ $event->recordedBy->user->name }} em {{ $event->created_at->setTimezone($timezone)->format('d/m/Y H:i') }}</p>
            @if($event->external_person_name)<p class="mt-1 text-sm">Pessoa de contato: {{ $event->external_person_name }}</p>@endif
            @if($event->condition_notes)<p class="mt-1 whitespace-pre-line text-sm">{{ $event->condition_notes }}</p>@endif
            @if($event->evidence)
                <a class="mt-1 inline-flex text-sm font-medium text-primary-600 hover:underline dark:text-primary-300" href="{{ route('private-files.download', ['tenant' => filament()->getTenant()->slug, 'identifier' => $event->evidence->identifier]) }}">{{ $event->evidence->original_name }}</a>
            @endif
        </div>
    @endforeach
</div>
