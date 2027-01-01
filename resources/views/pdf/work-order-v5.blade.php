@php
    use Carbon\CarbonImmutable;

    $day = static fn (?string $date) => filled($date) ? CarbonImmutable::parse($date)->format('d/m/Y') : '—';
    $quantity = static fn (string $value) => str_replace('.', ',', rtrim(rtrim(bcadd($value, '0', 3), '0'), '.'));
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <style>
        body { font: 12px/1.5 Arial, sans-serif; color: #172b3a; overflow-wrap:anywhere }
        h1 { font-size: 24px; margin: 8px 0; color:#184870 }
        h2 { font-size: 15px; margin: 18px 0 6px; border-bottom: 1px solid #bac9d2 }
        section { break-inside:avoid; margin:14px 0; padding:12px; background:#f3f7fa }
        p { white-space:pre-line; margin:4px 0 }
    </style>
</head>
<body>
<strong>{{ $snapshot['tenant']['legal_name'] }}</strong>
@if(filled($snapshot['tenant']['state_registration'] ?? null))
    <p>Insc. Estadual: {{ $snapshot['tenant']['state_registration'] }}</p>
@endif
<h1>Ordem de serviço {{ $snapshot['number'] }} · rev. {{ sprintf('%02d',$snapshot['revision_no']) }}</h1>
<p>{{ $snapshot['customer']['legal_name'] }} · {{ $snapshot['contact']['name']??'Sem contato' }}</p>
<p>Responsável · {{ $snapshot['coordinator'] }}</p>
@if(filled($snapshot['reviewer_name'] ?? null))
    <p>Análise crítica por: {{ $snapshot['reviewer_name'] }}</p>
@endif
<p>Liberação · {{ $snapshot['released_by'] }} · {{ CarbonImmutable::parse($snapshot['released_at'])->timezone($snapshot['tenant']['timezone'])->format('d/m/Y H:i') }}</p>
<p>Autorização · {{ $snapshot['authorization']['authorized_by_name']??'—' }} · {{ $snapshot['authorization']['reference']??'—' }}</p>
<h2>Planejamento</h2>
<p>{{ $snapshot['scope'] }}</p>
<p>Início previsto · {{ $day($snapshot['expected_start_date'] ?? null) }} · Entrega prevista · {{ $day($snapshot['expected_delivery_date'] ?? null) }}</p>
@foreach($snapshot['items'] as $item)
    <section>
        <strong>{{ $loop->iteration }}. {{ $item['description'] }} · {{ $quantity($item['quantity']) }} {{ $item['service']['billing_unit']??'' }}</strong>
        <p>{{ $item['planned_mode'] === 'field' ? 'Externo' : 'Laboratório' }} · {{ $item['location']['name']??'—' }} · {{ \App\Enums\ServiceClassification::tryFrom($item['classification_hint']??'')?->getLabel()??'—' }}</p>
        <p>{{ $item['type']['name']??'' }} · TAG {{ $item['asset']['tag']??'—' }} · Série {{ $item['asset']['serial_number']??'—' }}</p>
        <p>{{ $item['technical_instructions']??'' }}</p>
        <p>{{ $item['notes']??'' }}</p>
    </section>
@endforeach
@foreach($snapshot['responsibilities']??[] as $text)<p>{{ $text }}</p>@endforeach
<h2>Observação interna do laboratório</h2>
<p>{{ $snapshot['notes']??'—' }}</p>
</body>
</html>
