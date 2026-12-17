<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:; connect-src 'none'; base-uri 'none'; form-action 'none'">
<style>
body{font:12px Arial,sans-serif;color:#203b56;margin:0} h1{font-size:24px;margin:8px 0} h2{font-size:15px;margin:20px 0 8px} p{line-height:1.5} .banner{padding:10px;background:#fce9db;color:#813c18;font-weight:bold;border:1px solid #cb8052} .brand{height:44px;display:flex;align-items:center;gap:9px;font-size:15px;font-weight:bold;letter-spacing:0.8px}.brand img{width:44px;height:44px} .intro{display:flex;justify-content:space-between;align-items:center;border-bottom:2px solid #203b56;padding:12px 0} .qr{width:95px;height:95px} table{width:100%;border-collapse:collapse;table-layout:fixed} th,td{border:1px solid #bcc9d3;padding:7px;text-align:left} th{background:#eaf0f4} thead{display:table-header-group} tr{break-inside:avoid} .detail{display:grid;grid-template-columns:1fr 1fr;gap:6px;background:#f5f7fa;padding:12px} .muted{color:#4b6272} .note{border-top:1px solid #bcc9d3;margin-top:18px;padding:8px 0}
</style>
</head>
<body>
<div class="banner">DOCUMENTO DE DEMONSTRAÇÃO — SEM VALIDADE TÉCNICA</div>
<div class="intro"><div><div class="brand"><img src="data:image/png;base64,{{ $logo }}" alt="Logotipo fictício"><span>LAB DEMO<br><small>METROLOGIA FICTÍCIA</small></span></div><h1>Relatório técnico de manômetro</h1><p class="muted">Prova de renderização • DEV-008 • modelo demonstrativo v1</p></div><img class="qr" src="data:image/png;base64,{{ $qr }}" alt="QR demonstrativo"></div>
<h2>Identificação fictícia</h2>
<div class="detail"><span>Instrumento: manômetro analógico</span><span>TAG: DEMO-001</span><span>Faixa: 0–100 bar</span><span>Resolução: 0,1 bar</span><span>Temperatura: 23 ± 2 °C</span><span>Umidade relativa: 55 %</span></div>
<h2>Condições e rastreabilidade</h2>
<div class="detail"><span>Procedimento: DEMO-01 (fictício)</span><span>Padrão: DEMO-PAD-01 (fictício)</span><span>Cliente: Empresa de Demonstração</span><span>Método: comparação ilustrativa</span></div>
<h2>Resultados ilustrativos</h2>
<p>Valores fictícios para verificar a paginação, as unidades e os símbolos (µm, Δp, ±, °C, m³). Nenhum cálculo metrológico foi executado.</p>
<table><thead><tr><th>Ponto</th><th>Referência (bar)</th><th>Indicação (bar)</th><th>Observação</th></tr></thead><tbody>
@for ($i = 1; $i <= $rows; $i++)
<tr><td>{{ $i }}</td><td>10,00</td><td>10,01</td><td>Valor fictício</td></tr>
@endfor
</tbody></table>
<div class="note"><strong>Sem assinatura, emissão ou validade técnica.</strong><p>O QR direciona exclusivamente à página de demonstração. Dados utilizados apenas para avaliar a infraestrutura.</p></div>
</body>
</html>
