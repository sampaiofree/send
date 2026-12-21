@if ($tenant = filament()->getTenant())
    <div @class([
        'send-active-context min-w-0 items-center gap-2',
        'flex lg:hidden order-1' => $mobile ?? false,
        'hidden lg:flex border-s border-gray-200 ms-4 ps-4' => ! ($mobile ?? false),
    ])>
        <x-filament::icon icon="heroicon-o-building-office-2" class="size-4 shrink-0 text-gray-500" />
        <span class="truncate text-sm font-medium text-gray-800">{{ $tenant->getFilamentName() }}</span>
    </div>
@endif
