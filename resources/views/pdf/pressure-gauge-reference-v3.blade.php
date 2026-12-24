<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Certificado de calibração de manômetro</title>
<style>
    * { box-sizing: border-box; }
    body { font: 10px Arial, sans-serif; margin: 0; color: #1c3146; }
    header { border-bottom: 3px solid #1c3b55; margin-bottom: 15px; padding-bottom: 10px; }
    h1 { font-size: 19px; margin: 8px 0 4px; color: #1c3b55; }
    h2 { font-size: 12px; margin: 15px 0 5px; border-bottom: 1px solid #ced8e1; padding-bottom: 3px; break-after: avoid; }
    p { margin: 3px 0; line-height: 1.45; overflow-wrap: anywhere; white-space: pre-line; }
    .draft { color: #991b1b; font-weight: bold; font-size: 11px; }
    .heading-grid { display: grid; grid-template-columns: 1fr 78px; gap: 12px; align-items: start; }
    .verification { text-align: center; font-size: 9px; }
    .verification img { width: 70px; height: 70px; }
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 7px 20px; }
    .label { color: #64748b; font-size: 9px; display: block; }
    .value { font-weight: bold; }
    table { border-collapse: collapse; width: 100%; table-layout: fixed; font-size: 9px; margin: 8px 0; }
    td, th { padding: 6px 4px; border: 1px solid #d6dce2; text-align: left; vertical-align: top; overflow-wrap: anywhere; }
    th { background: #eef3f7; }
    tr { break-inside: avoid; }
    .standard { border: 1px solid #d6dce2; padding: 7px; margin: 5px 0; break-inside: avoid; }
</style>
</head>
<body>
@php
    $technical = $revision->technical_snapshot;
    $issuer = $revision->issuer_snapshot;
    $customer = $revision->customer_snapshot;
    $asset = $revision->asset_snapshot;
    $service = $revision->service_snapshot;
    $accredited = $revision->classification === 'accredited';
    $schema = \App\Services\Certificates\PressureGaugeTemplate::schema(true);
    $address = $customer['address'] ?? [];
    $street = implode(', ', array_filter([$address['street'] ?? null, $address['number'] ?? null, $address['complement'] ?? null], fn ($value) => filled($value)));
    $city = implode(' / ', array_filter([$address['city'] ?? null, $address['state'] ?? null], fn ($value) => filled($value)));
    $addressLabel = implode(' · ', array_filter([$street, $address['district'] ?? null, $city, $address['postal_code'] ?? null, $address['country'] ?? null], fn ($value) => filled($value)));
@endphp
<header>
    <div class="heading-grid"><div>
    <strong>{{ $issuer['legal_name'] }}</strong>
    @if(filled($issuer['tax_id'] ?? null))<p>CNPJ/CPF {{ $issuer['tax_id'] }}</p>@endif
    @if(filled($issuer['state_registration'] ?? null))<p>Insc. Estadual: {{ $issuer['state_registration'] }}</p>@endif
    <h1>Certificado de calibração de manômetro</h1>
    <p>Nº {{ $revision->public_token ? $revision->certificate->number->display_number : 'A atribuir' }} · Revisão {{ str_pad((string) $revision->revision_no, 2, '0', STR_PAD_LEFT) }} · {{ $accredited ? 'Acreditado' : 'Não acreditado' }}</p>
    <p class="draft">{{ $revision->public_token ? 'SEM VALIDADE TÉCNICA' : 'RASCUNHO — SEM VALIDADE TÉCNICA' }}</p>
    </div>@isset($qr)<div class="verification"><img src="data:image/png;base64,{{ $qr }}" alt="QR Code de verificação"><p>Verificação</p></div>@endisset</div>
</header>
<h2>Cliente e serviço</h2>
<div class="grid">
    <div><span class="label">Cliente</span><span class="value">{{ $customer['legal_name'] }}</span></div>
    <div><span class="label">Endereço</span>{{ $addressLabel ?: '-----' }}</div>
    <div><span class="label">{{ ($asset['installation']['type'] ?? null) === 'vessel' ? 'Navio' : 'Unidade' }}</span>{{ $asset['installation']['name'] ?? '-----' }}</div>
    <div><span class="label">Local da instalação</span>{{ implode(' – ', array_filter([$asset['sector']['name'] ?? null, $asset['location_detail'] ?? null], fn ($value) => filled($value))) ?: '-----' }}</div>
    <div><span class="label">OS</span>{{ $service['work_order_number'] }}</div>
    <div><span class="label">Solicitante</span>{{ $customer['contact'] ?? '—' }}</div>
    <div><span class="label">Local da calibração</span>{{ $service['location']['name'] ?? '—' }}</div>
    <div><span class="label">Serviço</span>{{ $service['name'] }}</div>
    <div><span class="label">Data real da calibração</span>{{ $revision->performed_on->format('d/m/Y') }}</div>
    <div><span class="label">Data de emissão</span>{{ $revision->issue_date?->format('d/m/Y') ?? 'Não definida' }}</div>
</div>
<h2>1 — Instrumento calibrado</h2>
<div class="grid">
    <div><span class="label">Equipamento</span>{{ $asset['name'] ?? $asset['internal_code'] }}</div>
    <div><span class="label">TAG / Identificação interna</span>{{ $asset['tag'] ?? '—' }} / {{ $asset['internal_code'] }}</div>
    <div><span class="label">Fabricante / Modelo</span>{{ $asset['manufacturer'] ?? '—' }} / {{ $asset['model'] ?? '—' }}</div>
    <div><span class="label">Número de série</span>{{ $asset['serial_number'] ?? '-----' }}</div>
    <div><span class="label">Faixa calibrada</span>{{ $technical['calibrated_range'] ?? '—' }}</div>
    <div><span class="label">Próxima intervenção</span>{{ $revision->next_due_date?->format('d/m/Y') ?? 'Não definida' }}</div>
</div>
@if(filled($asset['specifications'] ?? []))
    <h2>Especificações registradas</h2>
    <div class="grid">
        @foreach($asset['specification_fields'] ?? [] as $field)
            @if(array_key_exists($field['key'], $asset['specifications']))
                @php($value = $asset['specifications'][$field['key']])
                <div><span class="label">{{ $field['label'] }}</span>{{ is_bool($value) ? ($value ? 'Sim' : 'Não') : $value }} {{ $field['unit'] ?? '' }}</div>
            @endif
        @endforeach
    </div>
@endif
<h2>2 — Instrumentos padrão utilizados</h2>
@forelse($technical['standards'] ?? [] as $standard)
    <div class="standard grid">
        @foreach($schema['standards'] as $field => $label)
            @if($field !== 'traceability' && isset($standard[$field]))
                <div><span class="label">{{ $label }}</span>{{ $field === 'due_date' ? \Carbon\CarbonImmutable::parse($standard[$field])->format('d/m/Y') : $standard[$field] }}</div>
            @endif
        @endforeach
    </div>
@empty
    <p>Nenhum padrão informado.</p>
@endforelse
<h2>3 — Rastreabilidade dos padrões</h2>
@foreach($technical['standards'] ?? [] as $standard)
    @if(filled($standard['traceability'] ?? null))<p>{{ $standard['identifier'] ?? '' }} · {{ $standard['traceability'] }}</p>@endif
@endforeach
<p>{{ $technical['standards_notes'] ?? '' }}</p>
<h2>4 — Procedimento de calibração</h2>
@if(filled($technical['procedure_code'] ?? null))<p><strong>{{ $technical['procedure_code'] }}</strong></p>@endif
<p>{{ $technical['procedure_description'] ?? '—' }}</p>
<h2>5 — Informações da calibração</h2>
<div class="grid">
    <div><span class="label">Temperatura (°C)</span>{{ $technical['temperature'] ?? '—' }}@if(filled($technical['temperature_variation'] ?? null)) ± {{ $technical['temperature_variation'] }}@endif</div>
    <div><span class="label">Umidade relativa (%)</span>{{ $technical['humidity'] ?? '—' }}@if(filled($technical['humidity_variation'] ?? null)) ± {{ $technical['humidity_variation'] }}@endif</div>
    <div><span class="label">Fluido de ensaio</span>{{ $technical['test_fluid'] ?? '—' }}</div>
</div>
<p>{{ $technical['environment_notes'] ?? '' }}</p>
<h2>6 — Resultados da calibração</h2>
<p>Unidade SI: {{ $technical['si_unit'] ?? '—' }} · Unidade indicada: {{ $technical['indicated_unit'] ?? '—' }} · Leituras de referência: {{ $technical['reference_unit'] ?? '—' }} · Incerteza: {{ $technical['uncertainty_unit'] ?? '—' }}</p>
<table>
    <thead><tr>
        @foreach($schema['rows'] as $label)<th>{{ $label }}</th>@endforeach
    </tr></thead>
    <tbody>
        @forelse($technical['rows'] ?? [] as $row)
            <tr>@foreach($schema['rows'] as $field => $label)<td>{{ $row[$field] ?? '—' }}</td>@endforeach</tr>
        @empty
            <tr><td colspan="9">Nenhuma medição informada.</td></tr>
        @endforelse
    </tbody>
</table>
<p>{{ $technical['results_notes'] ?? '' }}</p>
<h2>7 — Características metrológicas</h2>
<div class="grid">
    @foreach(\App\Services\Certificates\PressureGaugeTemplate::REFERENCE_FIELDS as $key => $label)
        @if(in_array($key, ['hysteresis', 'repeatability', 'fiducial_error', 'fiducial_error_point', 'curve_intercept', 'curve_slope', 'curve_uncertainty', 'correlation_coefficient']) && filled($technical[$key] ?? null))
            <div><span class="label">{{ $label }}</span>{{ $technical[$key] }}</div>
        @endif
    @endforeach
</div>
@if(filled($technical['curve_intercept'] ?? null) || filled($technical['curve_slope'] ?? null))
    <p>Curva informada: Y = a + b × Pi, sendo Pi a pressão indicada.</p>
@endif
<h2>8 — Observações e próxima intervenção</h2>
<p>{{ $technical['observations'] ?? '—' }}</p>
@if($revision->due_date_source)<p>Origem do prazo: {{ \App\Services\Interventions\NextIntervention::SOURCES[$revision->due_date_source] }}</p>@endif
@if($revision->recurrence_value)<p>Periodicidade: {{ $revision->recurrence_value }} {{ mb_strtolower(\App\Services\Interventions\NextIntervention::UNITS[$revision->recurrence_unit]) }}</p>@endif
<p>{{ $revision->due_date_notes ?? '' }}</p>
<p>Os resultados apresentados se referem ao instrumento identificado e às condições registradas.</p>
@if($accredited)<p class="draft">A marca, a declaração de acreditação e o procedimento de assinatura aguardam homologação técnica.</p>@endif
</body>
</html>
