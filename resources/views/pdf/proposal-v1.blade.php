<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>{{ $technical ? 'Proposta técnico-comercial' : 'Proposta comercial' }} {{ $snapshot['number'] ?? 'Rascunho' }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Arial, sans-serif; color: #172b3a; font-size: 11px; line-height: 1.5; margin: 0; }
        h1,h2,p { margin: 0; }
        h1 { font-size: 24px; line-height: 1.2; color:#203b56; }
        h2 { font-size: 13px; color: #203b56; margin-bottom: 7px; }
        .heading { border-bottom: 2px solid #203b56; padding-bottom: 14px; display:flex; justify-content:space-between; gap:20px; align-items:center; }
        .issuer { font-size: 14px; font-weight:700; }
        .muted { color:#526575; }
        .logo { max-width: 115px; max-height: 57px; object-fit:contain; margin-bottom:4px; }
        .ident { text-align:right; flex-shrink:0; }
        .title { margin:20px 0 14px; }
        .grid { display:grid; grid-template-columns: 1.7fr 1fr; gap:12px; margin: 0 0 17px; }
        .box { border:1px solid #d8e0e7; border-radius:4px; padding:11px; }
        .label { color:#526575; font-size:10px; margin-bottom:2px; }
        .section { margin-top:17px; }
        table { width:100%; border-collapse:collapse; table-layout:fixed; }
        th { background:#203b56; color:white; padding:8px 6px; font-size:10px; text-align:left; }
        td { padding:9px 6px; vertical-align:top; border-bottom:1px solid #d8e0e7; overflow-wrap:anywhere; }
        thead { display:table-header-group; }
        tr { break-inside:avoid; }
        .right { text-align:right; }
        .money { text-align:right; white-space:nowrap; font-size:10.5px; }
        .description { font-weight:700; white-space:pre-wrap; overflow-wrap:anywhere; }
        .details { font-size:10px; color:#526575; white-space:pre-wrap; }
        .totals { margin:10px 0 0 auto; width:55%; break-inside:avoid; }
        .totals div { display:flex; justify-content:space-between; padding:6px 9px; border-bottom:1px solid #d8e0e7; }
        .totals .grand { background:#203b56; color:white; font-size:14px; font-weight:700; border-radius:0 0 4px 4px; }
        .terms { white-space:pre-wrap; overflow-wrap:anywhere; margin-bottom:9px; }
        .term-title { color:#526575; font-weight:700; }
        .body { overflow-wrap:anywhere; }
        .block { break-inside:avoid; }
    </style>
</head>
<body>
@php
    $money = fn ($value) => \App\Services\Proposals\ProposalTotals::format($value);
    $quantity = fn ($value) => str_replace('.', ',', rtrim(rtrim((string) $value, '0'), '.'));
    $date = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->format('d/m/Y') : 'A definir';
    $address = fn ($data) => implode(', ', array_filter(array_map(fn ($value) => is_scalar($value) ? (string) $value : null, $data ?? [])));
    $terms = $snapshot['terms'];
@endphp
<div class="heading">
    <div class="body">
        @if($logo)<img class="logo" src="data:image/png;base64,{{ $logo }}" alt="">@endif
        <p class="issuer">{{ $snapshot['issuer']['legal_name'] }}</p>
        <p class="muted">{{ implode(' · ', array_filter([$snapshot['issuer']['tax_id'] ? 'CNPJ '.$snapshot['issuer']['tax_id'] : null, $snapshot['issuer']['email'], $snapshot['issuer']['phone']])) }}</p>
        @if($snapshot['issuer']['address'])<p class="muted">{{ $address($snapshot['issuer']['address']) }}</p>@endif
    </div>
    <div class="ident">
        <p class="label">Proposta</p><p style="font-size:16px;font-weight:700;color:#203b56">{{ $snapshot['number'] ?? 'Rascunho' }}</p>
        <p class="muted">Revisão {{ str_pad((string)$snapshot['revision_no'],2,'0',STR_PAD_LEFT) }}</p>
    </div>
</div>
<div class="title"><h1>{{ $technical ? 'Proposta técnico-comercial' : 'Proposta comercial' }}</h1></div>
<div class="grid">
    <div class="box body">
        <p class="label">Cliente</p><strong>{{ $snapshot['customer']['legal_name'] }}</strong>
        @if($snapshot['customer']['tax_id'])<p>{{ $snapshot['customer']['tax_id'] }}</p>@endif
        @if($snapshot['contact'])<p>{{ $snapshot['contact']['name'] }}{{ $snapshot['contact']['email'] ? ' · '.$snapshot['contact']['email'] : '' }}</p>@endif
        @if($snapshot['location'])<p>{{ $snapshot['location']['name'] }}</p><p class="muted">{{ $address($snapshot['location']['address']) }}</p>@endif
    </div>
    <div class="box">
        <p class="label">Data da proposta</p><strong>{{ $date($terms['issue_date']) }}</strong>
        <p class="label" style="margin-top:6px">Válida até</p><strong>{{ $date($terms['valid_until']) }}</strong>
    </div>
</div>
@if(filled($terms['technical_scope']))
<div class="section"><h2>Escopo dos serviços</h2><p class="terms">{{ $terms['technical_scope'] }}</p></div>
@endif
<div class="section">
    <h2>Itens e valores</h2>
    <table>
        <colgroup><col style="width:43%"><col style="width:12%"><col style="width:15%"><col style="width:14%"><col style="width:16%"></colgroup>
        <thead><tr><th>Descrição</th><th class="right">Qtd.</th><th class="right">Unitário</th><th class="right">Desconto</th><th class="right">Total</th></tr></thead>
        <tbody>
            @foreach($snapshot['items'] as $item)
                <tr>
                    <td><p class="description">{{ $item['description'] }}</p><p class="details">{{ implode(' · ', array_filter([$item['asset']['tag'] ?? $item['asset']['internal_code'] ?? $item['type']['name'] ?? null, $item['planned_mode']==='field'?'Campo':'Laboratório', $item['location']['name'] ?? null])) }}</p>@if(filled($item['notes']))<p class="details">{{ $item['notes'] }}</p>@endif</td>
                    <td class="right">{{ $quantity($item['quantity']) }}<br><span class="muted">{{ $item['service']['billing_unit'] }}</span></td>
                    <td class="money">{{ $money($item['unit_price']) }}</td><td class="money">{{ $money($item['discount']) }}</td><td class="money"><strong>{{ $money($item['line_total']) }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="totals">
        <div><span>Subtotal</span><span>{{ $money($snapshot['totals']['subtotal']) }}</span></div>
        <div><span>Descontos</span><span>{{ $money($snapshot['totals']['discount_total']) }}</span></div>
        <div class="grand"><span>Valor total</span><span>{{ $money($snapshot['totals']['grand_total']) }}</span></div>
    </div>
</div>
@if($technical && (filled($terms['supplier_responsibilities']) || filled($terms['customer_responsibilities'])))
<div class="section"><h2>Responsabilidades das partes</h2>
    @foreach(['supplier_responsibilities'=>'Empresa prestadora','customer_responsibilities'=>'Cliente'] as $field=>$label)
        @if(filled($terms[$field]))<p class="term-title">{{ $label }}</p><p class="terms">{{ $terms[$field] }}</p>@endif
    @endforeach
</div>
@endif
<div class="section"><h2>Condições comerciais</h2>
    @foreach(['payment_terms' => 'Pagamento', 'delivery_terms' => 'Prazo de execução ou entrega', 'freight_terms' => 'Logística e frete', 'billing_instructions' => 'Instruções de faturamento', 'purchase_order_reference' => 'Referência do cliente', 'commercial_conditions' => 'Outras condições comerciais', 'notes' => 'Observações'] as $field=>$label)
        @if(filled($terms[$field]))<p class="term-title">{{ $label }}</p><p class="terms">{{ $terms[$field] }}</p>@endif
    @endforeach
</div>
</body></html>
