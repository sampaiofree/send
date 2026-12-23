<div class="space-y-1 text-sm text-gray-600 lg:hidden dark:text-gray-300">
    <div class="md:hidden">
        <p class="font-semibold text-primary-700 dark:text-primary-300">#{{ $record->display_number }} · {{ $state }}</p>
        <p>Qtd. solicitada · {{ $quantity }}</p>
    </div>
    @if($pending !== '—')<div class="font-semibold">{{ $pending }}</div>@endif
    <div class="text-xs">{{ $record->owner->user->name }} · {{ \Illuminate\Support\Carbon::parse($record->last_activity,'UTC')->timezone($zone)->format('d/m/Y H:i') }}</div>
</div>
