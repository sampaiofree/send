<span class="grid gap-2 text-[0.8125rem] leading-5 text-slate-600 md:gap-1 xl:hidden dark:text-gray-300">
    <span class="flex flex-wrap items-center gap-2 md:hidden">
        <span class="font-semibold">#{{ $record->display_number }}</span>
        <x-filament::badge :color="$color">{{ $state }}</x-filament::badge>
    </span>
    @if($pendingIcon)
        <span @class(['send-case-pending', 'fi-color-warning' => $pendingColor === 'warning'])>
            <x-filament::icon :icon="$pendingIcon" aria-hidden="true" />
            {{ $pending }}
        </span>
    @endif
    <span class="md:hidden">Qtd. solicitada · {{ $quantity }}</span>
    <span class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 text-xs">
        <span>{{ $record->owner->user->name }}</span>
        <span class="whitespace-nowrap lg:hidden">{{ \Illuminate\Support\Carbon::parse($record->last_activity, 'UTC')->timezone($zone)->format('d/m/Y H:i') }}</span>
    </span>
</span>
