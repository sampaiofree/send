<span class="block">{{ $record->code }}</span>
<span class="block md:hidden">{{ $record->type->getLabel() }}</span>
@if (filled($address = \App\Filament\Resources\CustomerResource::addressSummary($record->address)))
    <span class="block lg:hidden">{{ $address }}</span>
@endif
