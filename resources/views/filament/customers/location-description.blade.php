<span class="block md:hidden">{{ $record->locationType->name.($record->locationType->active ? '' : ' (inativo)') }}</span>
@if (filled($address = \App\Filament\Resources\CustomerResource::addressSummary($record->address)))
    <span class="block lg:hidden">{{ $address }}</span>
@endif
