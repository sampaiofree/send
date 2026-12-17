@if (filled($record->position))
    <span class="block">{{ $record->position }}</span>
@endif
@if (filled($record->email))
    <span class="block break-all md:hidden">{{ $record->email }}</span>
@endif
@foreach (\App\Services\Customers\PhoneNumbers::display($record->phones, $record->phone) as $phone)
    <span class="block lg:hidden">{{ $phone }}</span>
@endforeach
