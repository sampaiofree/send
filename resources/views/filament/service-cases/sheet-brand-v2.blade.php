@php use App\Services\Customers\TaxIdentifier; @endphp
<div class="pp-brand">
    <div>@if($sheet['logo'])<img src="{{ $sheet['logo'] }}" alt="Logotipo de {{ $issuer->legal_name }}">@endif</div>
    <div>
        <strong>{{ $issuer->legal_name }}</strong>
        <div>{{ $sheet['address'] }}</div>
        <div>
            @if(filled($issuer->tax_id ?? null))CNPJ Nº {{ TaxIdentifier::format($issuer->tax_id) }}@endif
            @if(filled($issuer->state_registration ?? null))<span>Insc. Estadual: {{ $issuer->state_registration }}</span>@endif
        </div>
        <div>{{ $issuer->email }}</div>
        <div>Tel.: {{ $issuer->phone }}</div>
    </div>
</div>
