@php
    use App\Services\Customers\TaxIdentifier;
    $issuer = $sheet['issuer'];
@endphp
<article class="proposal-paper order-paper" data-rows="20" data-row-height="16.8" data-details="5">
    <header>
        @if($revision->status === 'released')
            <div class="pp-edition">Via operacional · Revisão {{ $revision->displayNumber() }} · {{ $order->operational_status->getLabel() }}</div>
        @endif
        @include('filament.service-cases.sheet-brand-v2')
        <div class="pp-banner">
            <b>ORDEM DE SERVIÇO Nº {{ $sheet['number'] }}</b>
            <span>FM-COM-002  |  Rev. 07  |  Folha <span data-folio>1/1</span></span>
        </div>
        <div class="pp-client">
            <span>Cliente:</span><b>{{ $sheet['customer'] }}</b><span>Data de entrada:</span><b>{{ $sheet['entry'] }}</b>
            <span>Endereço:</span><b>{{ $sheet['customerAddress'] }}</b><span>Previsão de entrega:</span><b>{{ $sheet['delivery'] }}</b>
            <span>CNPJ/CPF:</span><b>{{ TaxIdentifier::format($sheet['taxId']) }}</b><span>Ordem de compra:</span><b>{{ $sheet['purchaseOrder'] }}</b>
            <span>Contato:</span><b>{{ $sheet['contact'] }}</b><span>Solicitante:</span><b>{{ $sheet['customer'] }}</b>
            <span>E-mail:</span><b>{{ $sheet['email'] }}</b><span>Autorizado por:</span><b>{{ $sheet['authorizedBy'] }}</b>
            <span>Local:</span><b>{{ $sheet['location'] }}</b><span>Análise crítica por:</span><b>{{ $sheet['reviewer'] }}</b>
        </div>
    </header>
    <table aria-label="Itens da ordem de serviço">
        <colgroup>
            <col style="width:24.72pt"><col style="width:24.98pt"><col style="width:62.04pt">
            <col style="width:70.56pt"><col style="width:132.48pt"><col style="width:215.6pt">
        </colgroup>
        <thead><tr><th>Item</th><th>Qtd</th><th>Serviço</th><th>Tipo de serviço</th><th>Instrumento / equipamento</th><th>Faixa  |  TAG  |  Pontos e observação</th></tr></thead>
        <tbody>
            @foreach($sheet['rows'] as $row)
                <tr><td>{{ $loop->iteration }}</td><td>{{ $row['quantity'] }}</td><td>{{ $row['service'] }}</td><td>{{ $row['type'] }}</td><td>{{ $row['instrument'] }}</td><td>{{ $row['details'] }}@if($sheet['multipleLocations'] && $row['place']){{ ' · '.$row['place'] }}@endif</td></tr>
            @endforeach
        </tbody>
    </table>
    <div class="pp-terms">
        <section>
            <h3>Observações</h3>
            <div class="pp-notes">{{ $sheet['notes'] }}</div>
        </section>
        <section>
            <h3>Conclusão da O.S.</h3>
            <div class="order-completion">
                <span>Data da liberação: ____/____/________</span><span>NF: ____________________</span>
                <span>Responsável (nome): ______________________________</span><span>Visto: ____________________</span>
                <span>Instrumentos retirados por: _________________________</span><span>em ____/____/________</span>
            </div>
        </section>
    </div>
</article>
