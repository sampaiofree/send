@if ($tenant = filament()->getTenant())
    <div @class([
        'send-active-context min-w-0 items-center gap-2',
        'flex lg:hidden order-1' => $mobile ?? false,
        'hidden lg:flex border-s border-gray-200 ms-4 ps-4 dark:border-white/10' => ! ($mobile ?? false),
    ])>
        @php($preview = \App\Filament\Support\CompanyLogoPreview::forNavigation($tenant))
        <img @if($preview) src="{{ $preview }}" @endif alt="" class="h-7 max-w-14 shrink-0 rounded bg-white p-0.5 object-contain" />
        <x-filament::icon icon="heroicon-o-building-office-2" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />
        <span class="truncate text-sm font-medium text-gray-800 dark:text-gray-200">{{ $tenant->getFilamentName() }}</span>
    </div>
@endif
