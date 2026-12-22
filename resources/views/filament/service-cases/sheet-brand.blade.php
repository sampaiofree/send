@php use App\Services\Customers\TaxIdentifier; @endphp
<div class="pp-brand">
    <div>@if($sheet['logo'])<img src="{{ $sheet['logo'] }}" alt="Logotipo de {{ $issuer->legal_name }}">@endif</div>
    <div>
        <strong>{{ $issuer->legal_name }}</strong>
        <div>{{ $sheet['address'] }}</div>
        <div>CNPJ Nº {{ TaxIdentifier::format($issuer->tax_id) }}　 Insc. Estadual:</div>
        <div>{{ $issuer->email }}</div>
        <div>Tel.: {{ $issuer->phone }}</div>
    </div>
</div>
