@php
    use App\Services\Customers\PhoneNumbers;

    $isLocation = $person instanceof \App\Models\CustomerLocation;
    $phones = $isLocation
        ? (PhoneNumbers::display(PhoneNumbers::fromLegacy($person->phone)) ?: array_filter([$person->phone]))
        : PhoneNumbers::display($person->phones, $person->phone);
@endphp
<div>
    <dt>{{ $isLocation ? 'Telefone de contato' : 'Telefones' }}</dt>
    @forelse($phones as $phone)
        <dd>
            @if(preg_match('/^\+[0-9 ().-]+$/D', $phone))
                <a href="tel:+{{ preg_replace('/\D/', '', $phone) }}">{{ $phone }}</a>
            @else
                {{ $phone }}
            @endif
        </dd>
    @empty
        <dd>Não informados</dd>
    @endforelse
</div>
<div>
    <dt>{{ $isLocation ? 'E-mail de contato' : 'E-mail' }}</dt>
    <dd>
        @if(filled($person->email))
            <a href="mailto:{{ $person->email }}">{{ $person->email }}</a>
        @else
            Não informado
        @endif
    </dd>
</div>
