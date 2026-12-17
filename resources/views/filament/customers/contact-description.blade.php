@if (filled($record->position))
    <span class="block">{{ $record->position }}</span>
@endif
@if (filled($record->email))
    <span class="block break-all md:hidden">{{ $record->email }}</span>
@endif
@if (filled($record->phone))
    <span class="block lg:hidden">{{ $record->phone }}</span>
@endif
