@php
    use App\Services\Certificates\PressureGaugeTemplate;
    use App\Services\Interventions\NextIntervention;
    use Illuminate\Support\Str;

    $tech = $revision->technical_snapshot;
    $asset = $revision->asset_snapshot;
    $customer = $revision->customer_snapshot;
    $service = $revision->service_snapshot;
    $issuer = $revision->issuer_snapshot;
    $accredited = $revision->classification === 'accredited';
    $number = $revision->public_token ? $revision->certificate->number->display_number : 'A atribuir';
    $taxId = preg_replace('/\D/', '', $issuer['tax_id'] ?? '');
    $send = $taxId === '08833240000189';
    $referenceLogo = $send && empty($logo);
    if ($referenceLogo) {
        $logo = base64_encode(file_get_contents(resource_path('pdf/gauge-v4/send.png')));
    }
    $join = static fn (array $values, string $separator = ' - ') => implode($separator, array_filter($values, filled(...)));
    $address = static fn ($data) => $join([
        $join([$data['street'] ?? null, $data['number'] ?? null, $data['complement'] ?? null,
            $data['district'] ?? null, $data['city'] ?? null], ', '), $data['state'] ?? null,
        filled($data['postal_code'] ?? null) ? 'CEP: '.$data['postal_code'] : null,
        ($data['country'] ?? 'BR') === 'BR' ? null : $data['country'],
    ]);
    $specs = [];
    $extra = [];
    foreach ($asset['specification_fields'] ?? [] as $field) {
        $value = $asset['specifications'][$field['key']] ?? null;
        if (blank($value)) {
            continue;
        }
        $key = match (Str::slug($field['label'])) {
            'faixa', 'faixa-de-indicacao', 'faixa-de-medicao' => 'range',
            'faixa-inicial' => 'lower', 'faixa-final' => 'upper', 'unidade' => 'unit',
            'resolucao' => 'resolution',
            'classe', 'classe-de-exatidao', 'classe-de-exatidao-tolerancia' => 'accuracy',
            'tipo-de-rosca', 'tipo-da-rosca' => 'thread',
            'diametro-de-rosca', 'diametro-da-rosca' => 'diameter',
            default => null,
        };
        $formatted = $join([is_bool($value) ? ($value ? 'Sim' : 'Não') : $value, $field['unit'] ?? null], ' ');
        if ($key && !isset($specs[$key])) {
            $specs[$key] = $formatted;
        } else {
            $extra[] = $field['label'].': '.$formatted;
        }
    }
    $limits = $join([$specs['lower'] ?? null, $specs['upper'] ?? null], ' a ');
    $range = $join([$specs['range'] ?? null, $limits], ' · ');
    $unit = $specs['unit'] ?? null;
    if ($unit && Str::endsWith($range, $unit)) {
        $unit = null;
    }
    $location = $service['location'] ?? [];
    $rows = $tech['rows'] ?? [];
    $indicated = $tech['indicated_unit'] ?? '';
    $reference = $tech['reference_unit'] ?? '';
    $source = $revision->due_date_source;
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Certificado de calibração {{ $number }}</title>
<style>
    @font-face { font-family: Gauge; font-weight: 400; src: url(data:font/ttf;base64,{{ base64_encode(file_get_contents(resource_path('pdf/gauge-v4/cambria-regular-subset.ttf'))) }}) format('truetype'); }
    @font-face { font-family: Gauge; font-weight: 700; src: url(data:font/ttf;base64,{{ base64_encode(file_get_contents(resource_path('pdf/gauge-v4/cambria-bold-subset.ttf'))) }}) format('truetype'); }
    @page {
        size: A4; margin: 20pt 42pt 16pt 52pt;
        @top-left { content: "{{ $revision->public_token ? 'SEM VALIDADE TÉCNICA' : 'RASCUNHO — SEM VALIDADE TÉCNICA' }}"; font: bold 8pt "Times New Roman", serif; }
        @bottom-right { content: "Página " counter(page) " de " counter(pages); font: 7pt Gauge, serif; vertical-align: bottom; padding-bottom: 2pt; }
    }
    @page :first { @top-left { content: none; } }
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { padding-left: 5.75pt; color: black; font: 8.04pt/9.12pt Gauge, Cambria, "Times New Roman", serif; overflow-wrap: anywhere; print-color-adjust: exact; }
    main { width: 462pt; }
    h1, h2, strong, table { font-weight: 700; }
    h2 { font-size: inherit; break-after: avoid; }
    .mast { min-height: 67pt; position: relative; }
    .logo { width: 152pt; height: 55pt; object-fit: contain; position: absolute; top: 5.5pt; left: 2pt; }
    .logo.reference { object-fit: fill; }
    .brand { display: flex; align-items: center; font-weight: bold; font-size: 14pt; min-height: 67pt; width: 300pt; line-height: 16pt; }
    .seal { position: absolute; top: 0; right: 0; width: 54.7pt; height: 87pt; }
    .qr { position: absolute; top: 0; right: 72pt; width: 62pt; height: 62pt; }
    h1 { font-size: 14.04pt; line-height: 17pt; margin: 0 61pt 5pt 1pt; }
    .issuer, .client { font-size: 9pt; line-height: 9.6pt; }
    .issuer strong { font-family: "Times New Roman", serif; }
    .client { margin: 4pt 0 4pt; font-weight: bold; }
    .order { margin-top: 2.5pt; }
    .instruments { display: grid; grid-template-columns: 276pt 178pt; gap: 8pt; }
    .indent { padding-left: 8.6pt; }
    .standard, .end, tr, .conditions, .curve { break-inside: avoid; }
    .procedure { margin: 5pt 0; }
    .procedure p { margin-left: 11pt; line-height: 10.2pt; min-height: 20.4pt; }
    p { white-space: pre-line; }
    .conditions, .metrics, .coefficients, .units { display: grid; padding-left: 8.6pt; }
    .conditions { grid-template-columns: 150pt 157pt auto; }
    .results { margin-top: 4pt; }
    table { border-collapse: collapse; table-layout: fixed; width: 464pt; margin-left: -2pt; border: 1.6pt solid; font: bold 8.04pt/8pt Gauge, Cambria, "Times New Roman", serif; text-align: center; }
    th, td { height: 9.12pt; border: .75pt solid; }
    th { background: #c0c0c0; }
    thead { display: table-header-group; }
    thead tr:nth-child(2) th { height: 11.5pt; line-height: 10.1pt; }
    .veff { font-size: 10pt; }
    .curve { margin: 2pt 0; }
    .metrics { grid-template-columns: 131pt 162pt auto; }
    .coefficients { grid-template-columns: 196pt auto; }
    .observations { line-height: 8.4pt; min-height: 59pt; text-align: justify; }
    .observations .manual { text-align: left; white-space: pre-line; }
    .observations p, .notes p { padding-left: 9pt; text-indent: -9pt; }
    .units { text-align: left; grid-template-columns: 113pt 123pt auto; padding: 0; }
    .dates { display: grid; grid-template-columns: 150pt 165pt 147pt; padding-top: 27pt; }
    .signatory { font-size: 10pt; line-height: 12pt; margin: 21pt 0 -7pt 153pt; }
    .notes { line-height: 8.5pt; min-height: 62pt; }
    .notes h2 { margin-bottom: 3pt; }
    footer { width: 494pt; margin: 3pt 0 0 -2pt; border-top: 2pt solid; text-align: center; font-weight: bold; line-height: 11pt; }
</style>
</head>
<body>
<main>
    <header>
        <div class="mast">
            @if(!empty($logo))<img class="logo{{ $referenceLogo ? ' reference' : '' }}" src="data:image/png;base64,{{ $logo }}" alt="Logotipo">
            @else<div class="brand">{{ $issuer['trade_name'] ?? $issuer['legal_name'] }}</div>@endif
            @isset($qr)<img class="qr" src="data:image/png;base64,{{ $qr }}" alt="Verificação">@endisset
            @if($accredited)<div class="seal"></div>@endif
        </div>
        <h1>CERTIFICADO DE CALIBRAÇÃO &nbsp; Nº - {{ $number }}</h1>
        <div class="issuer">
            <div>{{ $send ? 'SEND LABORATÓRIO DE CALIBRAÇÃO E ENSAIO' : $issuer['legal_name'] }}</div>
            <div>{{ $accredited ? 'Acreditado' : 'Não acreditado' }} · Revisão {{ str_pad($revision->revision_no, 2, '0', STR_PAD_LEFT) }} · <strong>{{ $revision->public_token ? 'SEM VALIDADE TÉCNICA' : 'RASCUNHO — SEM VALIDADE TÉCNICA' }}</strong></div>
        </div>
        <div class="client">
            <div>Cliente: {{ $customer['legal_name'] }}</div>
            <div>Endereço: {{ $address($customer['address'] ?? []) ?: '-----' }}</div>
            <div>Solicitante: {{ $customer['contact'] ?? '-----' }}</div>
            <div class="order">Ordem de Serviço: {{ $service['work_order_number'] }}</div>
        </div>
    </header>
    <div class="instruments">
        <section>
            <h2>1 - Instrumento calibrado:</h2>
            <div class="indent">
                <div>Instrumento: {{ $asset['name'] ?? $asset['internal_code'] ?? '-----' }}</div>
                <div>TAG: {{ $asset['tag'] ?? $asset['internal_code'] ?? '-----' }}</div>
                <div>No. Série/Referência: {{ $asset['serial_number'] ?? '-----' }}</div>
                <div>Faixa de Indicação: {{ $join([$range, $unit], ' ') ?: '-----' }}</div>
                <div>Faixa Calibrada: {{ $tech['calibrated_range'] ?? '-----' }}</div>
                <div>Resolução: {{ $specs['resolution'] ?? '-----' }}</div>
                <div>Classe de Exatidão/Tolerância: {{ $specs['accuracy'] ?? '-----' }}</div>
                <div>Fabricante: {{ $join([$asset['manufacturer'] ?? null, $asset['model'] ?? null], ' / ') ?: '-----' }}</div>
                <div>Prox. Calibração: &ensp; <strong>{{ $revision->next_due_date?->format('d/m/Y') ?? 'Não definida' }}@if($source) ({{ $source === 'customer' ? 'Solicitado pelo cliente' : NextIntervention::SOURCES[$source] }})@endif</strong></div>
                <div>Local da Instalação: {{ $join([$asset['sector']['name'] ?? null, $asset['location_detail'] ?? null], ' – ') ?: '-----' }}</div>
                <div>{{ ($asset['installation']['type'] ?? null) === 'vessel' ? 'Navio' : 'Unidade' }}: {{ $asset['installation']['name'] ?? '-----' }}</div>
                <div>Tipo de Rosca: {{ $specs['thread'] ?? '-----' }}</div>
                <div>Diâmetro da Rosca: {{ $specs['diameter'] ?? '-----' }}</div>
                @foreach($extra as $line)<div>{{ $line }}</div>@endforeach
            </div>
        </section>
        <section>
            <h2>2 - Instrumento Padrão Utilizado na Calibração:</h2>
            @foreach(($tech['standards'] ?? [[]]) as $standard)
                <div class="standard indent">
                    <div>Instrumento: {{ $standard['instrument'] ?? '-----' }}</div>
                    <div>Identificação: {{ $standard['identifier'] ?? '-----' }}</div>
                    <div>Nº Série: {{ $standard['serial_number'] ?? '-----' }}</div>
                    <div>Nº. Certificado: {{ $standard['certificate_number'] ?? '-----' }} @if(isset($standard['laboratory']))( {{ $standard['laboratory'] }} )@endif</div>
                    <div>Incerteza: {{ $standard['uncertainty'] ?? '-----' }} {{ $standard['uncertainty_unit'] ?? '' }}</div>
                    <div>Data Validade: {{ isset($standard['due_date']) ? \Carbon\CarbonImmutable::parse($standard['due_date'])->format('d/m/Y') : '-----' }}</div>
                </div>
            @endforeach
            <h2>3 - Rastreabilidade do Padrão</h2>
            @foreach(($tech['standards'] ?? [[]]) as $standard)
                <div class="indent">@if(count($tech['standards'] ?? []) > 1){{ $standard['identifier'] ?? $loop->iteration }} · @endif Certificado Nº: {{ $standard['traceability'] ?? '-----' }}</div>
            @endforeach
            <p class="indent">{{ $tech['standards_notes'] ?? '' }}</p>
        </section>
    </div>
    <section class="procedure">
        <h2>4 - Procedimento de Calibração:</h2>
        <p>{{ $join([$tech['procedure_code'] ?? null, $tech['procedure_description'] ?? null]) ?: '-----' }}</p>
    </section>
    <h2>5 - Informações da Calibração:</h2>
    <div class="conditions">
        <div>Temperatura: ( {{ $tech['temperature'] ?? '-----' }}@isset($tech['temperature_variation']) ± {{ $tech['temperature_variation'] }}@endisset ) °C</div>
        <div>Umidade relativa: ( {{ $tech['humidity'] ?? '-----' }}@isset($tech['humidity_variation']) ± {{ $tech['humidity_variation'] }}@endisset ) % ur</div>
        <div>Fluido de Teste: {{ $tech['test_fluid'] ?? '-----' }}</div>
    </div>
    <p class="indent">{{ $tech['environment_notes'] ?? '' }}</p>
    <h2 class="results">6 - Resultados da Calibração:</h2>
    <table>
        <colgroup>
            @foreach([57,56,46,50,47,51,46,56,55] as $width)<col style="width:{{ $width }}pt">@endforeach
        </colgroup>
        <thead>
            <tr><th colspan="2">PRESSÃO INDICADA</th><th colspan="7">LEITURAS NO INSTRUMENTO PADRÃO</th></tr>
            <tr>
                <th rowspan="2">SI</th><th rowspan="2">Instrumento<br>a calibrar</th>
                <th colspan="2">1º Ciclo</th><th colspan="2">2º Ciclo</th>
                <th rowspan="2">Incerteza<br>"U"</th><th rowspan="3">Fator de<br>Abrangência<br>k</th><th rowspan="3" class="veff">Veff</th>
            </tr>
            <tr><th>Carrego</th><th>Descarrego</th><th>Carrego</th><th>Descarrego</th></tr>
            <tr>
                <th>{{ $tech['si_unit'] ?? '' }}</th>
                @if($indicated === $reference)<th colspan="5">{{ $indicated }}</th>
                @else<th>{{ $indicated }}</th><th colspan="4">{{ $reference }}</th>@endif
                <th>{{ $tech['uncertainty_unit'] ?? '' }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach(array_pad($rows, 11, []) as $row)
                <tr>@foreach(PressureGaugeTemplate::REFERENCE_RESULT_FIELDS as $key => $label)<td>{{ $row[$key] ?? '' }}</td>@endforeach</tr>
            @endforeach
        </tbody>
    </table>
    <p>{{ $tech['results_notes'] ?? '' }}</p>
    <section class="curve">
        <h2>7 - Características metrológicas apresentadas:</h2>
        <div class="metrics">
            <div>Histerese: &nbsp; {{ $tech['hysteresis'] ?? '-----' }} %</div>
            <div>Repetibilidade: &nbsp; {{ $tech['repeatability'] ?? '-----' }} %</div>
            <div>Erro Fiducial: &nbsp; {{ $tech['fiducial_error'] ?? '-----' }} % @isset($tech['fiducial_error_point'])(Ponto {{ $tech['fiducial_error_point'] }})@endisset</div>
        </div>
        <div class="indent">Curva de Calibração: Y = a + b * Pi &emsp;&emsp; a = {{ $tech['curve_intercept'] ?? '-----' }} &emsp; b = {{ $tech['curve_slope'] ?? '-----' }}</div>
        <div class="indent">Pi = Pressão indicada pelo manômetro em calibração</div>
        <div class="coefficients">
            <div>Incerteza da Curva= {{ $tech['curve_uncertainty'] ?? '-----' }} {{ $reference }}</div>
            <div>Coeficiente de Correlação= {{ $tech['correlation_coefficient'] ?? '-----' }}</div>
        </div>
    </section>
    <section class="observations">
        <h2>8 - Observações:</h2>
        <p>a) A incerteza expandida "U" de medição relatada é declarada como a incerteza padrão de medição multiplicada pelo fator de abrangência "k". O fator de abrangência depende da distribuição de probabilidade e dos graus de liberdade efetivos da medição. Os graus de liberdade efetivos são indicados por "Veff".<br>Os valores de "k" e "Veff" são apresentados na tabela 6 - Resultados da calibração.</p>
        @if(strtolower($indicated) === 'psi' && ($tech['si_unit'] ?? '') === 'MPa' && strtolower($reference) === 'psi')
            <div class="units"><div>b) 1 MPa = 145,0377 psi</div><div>1 psi = 0,06894757 bar</div><div>(MPa = Unidade de Pressão do Sistema Internacional)</div></div>
        @else
            <p>b) As unidades de pressão e de incerteza são as indicadas na tabela de resultados.</p>
        @endif
        <p>c) Esta calibração não isenta o instrumento do controle metrológico estabelecido na regulamentação metrológica.</p>
        <div class="manual">{{ $tech['observations'] ?? '' }}</div>
        @if($revision->recurrence_value)<div>Periodicidade: {{ $revision->recurrence_value }} {{ mb_strtolower(NextIntervention::UNITS[$revision->recurrence_unit]) }}</div>@endif
        <div class="manual">{{ $revision->due_date_notes ?? '' }}</div>
    </section>
    <section class="end">
        <div class="dates">
            <div>Data da Calibração: &emsp; {{ $revision->performed_on->format('d/m/Y') }}</div>
            <div></div><div>Data da Emissão: &emsp;&nbsp; {{ $revision->issue_date?->format('d/m/Y') ?? '-----' }}</div>
        </div>
        <h2 class="signatory">Signatário Autorizado</h2>
        <div class="notes">
            <h2>Notas:</h2>
            <p>1 - A reprodução do certificado para outros fins só poderá ser feita integralmente sem rasuras ou quaisquer alterações.</p>
            <p>2 - Os resultados deste certificado referem-se exclusivamente ao instrumento submetido à calibração, nas condições especificadas, não sendo extensivos a quaisquer lotes ou similares.</p>
            <p>3 - Local da calibração: {{ $location['name'] ?? '-----' }}</p>
            @if($accredited)<p>4 - A marca, a declaração de acreditação e o procedimento de assinatura aguardam homologação técnica.</p>@endif
        </div>
        <footer>
            <div>{{ $join([$address($issuer['address'] ?? []), filled($taxId) ? (strlen($taxId) === 11 ? 'CPF: ' : 'CNPJ: ').$issuer['tax_id'] : null, filled($issuer['state_registration'] ?? null) ? 'Insc. Estadual: '.$issuer['state_registration'] : null]) }}</div>
            <div>{{ $join([filled($issuer['phone'] ?? null) ? 'Tels: '.$issuer['phone'] : null, $join([filled($issuer['email'] ?? null) ? 'Email: '.$issuer['email'] : null, $issuer['website'] ?? null], ' / ')]) }}</div>
        </footer>
    </section>
</main>
</body>
</html>
