<div class="lg:hidden">
    <div class="md:hidden">#{{ $record->display_number }} · {{ $state }}<br>Qtd. solicitada · {{ $quantity }}</div>
    @if($pending !== '—')<div class="font-semibold">{{ $pending }}</div>@endif
    <div>{{ $record->owner->user->name }} · {{ \Illuminate\Support\Carbon::parse($record->last_activity,'UTC')->timezone($zone)->format('d/m/Y H:i') }}</div>
</div>
