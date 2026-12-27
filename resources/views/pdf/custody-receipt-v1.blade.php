<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Recibo de entrega de equipamentos</title>
    <style>
        body { margin: 0; color: #172b3a; font: 11pt Arial, sans-serif; }
        h1 { margin: 3mm 0 4mm; font-size: 22pt; }
        .issuer { margin: 0; font-size: 10pt; font-weight: bold; }
        .details { display: grid; grid-template-columns: 1.4fr 1fr; gap: 4mm 8mm; padding: 5mm 0; border-top: 2px solid #233f52; border-bottom: 1px solid #c9d4dc; }
        .details p { margin: 0; overflow-wrap: anywhere; }
        .label { display: block; color: #41576a; margin-bottom: 1mm; font-size: 9pt; }
        table { width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 10pt; }
        thead { display: table-header-group; background-color: #eef3f6; text-align: left; }
        tr { break-inside: avoid; }
        th, td { padding: 2.5mm; border-bottom: 1px solid #c9d4dc; vertical-align: top; overflow-wrap: anywhere; }
    </style>
</head>
<body>
    <p class="issuer">
        {{ $snapshot['company']['legal_name'] }}
        @if(filled($snapshot['company']['tax_id'] ?? null)) · {{ $snapshot['company']['tax_id'] }} @endif
    </p>
    <h1>Recibo de entrega de equipamentos</h1>

    <div class="details">
        <p><span class="label">Cliente</span>{{ $snapshot['customer']['legal_name'] }}
            @if(filled($snapshot['customer']['tax_id'] ?? null)) · {{ $snapshot['customer']['tax_id'] }} @endif
        </p>
        <p><span class="label">Atendimento</span>{{ $snapshot['case_number'] }}</p>
        <p><span class="label">Emitido em</span>{{ $issuedAt->format('d/m/Y H:i:s') }}</p>
        <p><span class="label">Total de equipamentos recebidos</span><strong>{{ count($snapshot['equipment']) }}</strong></p>
    </div>

    <p>Confirmamos o recebimento dos equipamentos relacionados abaixo.</p>

    <table>
        <colgroup><col style="width: 20%"><col style="width: 40%"><col style="width: 20%"><col style="width: 20%"></colgroup>
        <thead><tr><th scope="col">Código</th><th scope="col">Equipamento</th><th scope="col">TAG</th><th scope="col">Nº de série</th></tr></thead>
        <tbody>
            @foreach($snapshot['equipment'] as $equipment)
                <tr>
                    <td>{{ $equipment['internal_code'] ?? '—' }}</td>
                    <td>{{ $equipment['name'] ?? '—' }}</td>
                    <td>{{ $equipment['tag'] ?? '—' }}</td>
                    <td>{{ $equipment['serial_number'] ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
