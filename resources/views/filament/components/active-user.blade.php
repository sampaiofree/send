@if ($user = filament()->auth()->user())
    <span class="hidden max-w-64 truncate text-sm font-medium text-gray-700 md:block">{{ $user->name }}</span>
@endif
