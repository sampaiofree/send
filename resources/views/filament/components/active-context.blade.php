@if ($tenant = filament()->getTenant())
    @php($preview = \App\Filament\Support\CompanyLogoPreview::forNavigation($tenant))
    <div class="send-active-context min-w-0 lg:ms-3">
        <a href="{{ filament()->getHomeUrl() }}" class="block w-fit max-w-full rounded">
            <img @if($preview) src="{{ $preview }}" @endif alt="{{ $tenant->getFilamentName() }}"
                class="h-11 max-w-[min(100%,7rem)] rounded bg-white p-0.5 object-contain"
                x-on:error="$el.removeAttribute('src')" />
        </a>
        <span class="block truncate text-sm font-medium text-gray-800 lg:border-s lg:border-gray-200 lg:ps-3 dark:text-gray-200 dark:lg:border-white/10">{{ $tenant->getFilamentName() }}</span>
    </div>
@endif
