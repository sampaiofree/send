@if ($user = filament()->auth()->user())
    <span class="hidden max-w-64 truncate text-sm font-medium text-gray-700 md:block dark:text-gray-200">{{ $user->name }}</span>
@endif
