@php
    use App\Enums\CustomerPersonType;
    use App\Services\Customers\TaxIdentifier;
    use App\Filament\Resources\CustomerRequestResource;
    use App\Filament\Resources\ProposalResource;
    $issuer = $sheet['issuer'];
    $customer = $case->customer;
    $terms = $sheet['terms'];
    $warning = $working?->reviewWarning();
    $draft = $proposal?->draftRevision;
    $prepareUrl = null;
    if (!$proposal && $request) {
        if (Gate::allows('convert', $request)) {
            $prepareUrl = ProposalResource::getUrl('create', ['source_request' => $request->id]);
        } elseif (CustomerRequestResource::canEdit($request)) {
            $prepareUrl = CustomerRequestResource::getUrl('edit', ['record' => $request, 'aba' => 'proposta']);
        }
    }
@endphp
<section class="proposal-view" aria-label="Proposta do atendimento">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-lg font-semibold">Proposta</h2>
            @if($case->commercial_changes || !$working)
                <x-filament::badge color="gray">Em preparação</x-filament::badge>
            @else
                <x-filament::badge :color="$working->statusColor()">Revisão {{ $working->displayNumber() }} · {{ $working->statusLabel() }}</x-filament::badge>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="min-h-11 cursor-pointer px-2 text-sm font-medium text-gray-600 underline-offset-4 hover:underline" data-sheet-zoom aria-pressed="false" wire:ignore>Ampliar</button>
            @if($edit['proposal'])
                <x-filament::button tag="a" :href="$edit['proposal']" color="gray" icon="heroicon-o-pencil-square" :aria-label="$draft ? 'Editar proposta' : 'Editar para revisão'">
                    @if($draft)
                        Editar<span class="hidden sm:inline"> proposta</span>
                    @else
                        Editar para revisão
                    @endif
                </x-filament::button>
            @endif
            @if($draft && !$warning && !$case->commercial_changes)
                {{ $this->issueAction }}
            @elseif($prepareUrl)
                <x-filament::button tag="a" :href="$prepareUrl" icon="heroicon-o-document-plus">Gerar proposta</x-filament::button>
            @endif
        </div>
    </div>
    @if($warning)
        <div role="alert" class="mb-4 rounded-lg bg-warning-50 p-3 text-sm text-warning-800">{{ $warning }}</div>
    @endif
    <div class="proposal-scroll" tabindex="0" aria-label="Folhas da proposta">
        <div class="overflow-clip" wire:ignore><div class="proposal-sheets">
            <article class="proposal-paper">
                <header>
                    @include('filament.service-cases.sheet-brand')
                    <div class="pp-banner">
                        <b>PROPOSTA Nº {{ $proposal?->number?->display_number ?? $case->display_number }}</b>
                        <span>FM-COM-001  |  Rev. 07  |  Folha <span data-folio>1/1</span></span>
                    </div>
                    <div class="pp-client">
                        <span>Cliente:</span><b>{{ $customer->legal_name }}</b><span>Data:</span><b>{{ $sheet['date'] }}</b>
                        <span>{{ $customer->person_type === CustomerPersonType::Individual ? 'CPF' : 'CNPJ' }}:</span><b>{{ TaxIdentifier::format($customer->tax_id) }}</b><span>Ordem de compra:</span><b>{{ $terms['purchase_order_reference'] ?? '' }}</b>
                        <span>Contato:</span><b>{{ $sheet['contact'] }}</b><span>Solicitante:</span><b>{{ $customer->legal_name }}</b>
                        <span>Telefone:</span><b>{{ $sheet['phone'] }}</b><span></span><span></span>
                        <span>E-mail:</span><b>{{ $sheet['email'] }}</b>
                    </div>
                </header>
                <table aria-label="Itens da proposta">
                    <colgroup>
                        <col style="width:25.8pt"><col style="width:25.824pt"><col style="width:266.926pt">
                        <col style="width:94.71pt"><col style="width:55.92pt"><col style="width:60.24pt">
                    </colgroup>
                    <thead><tr><th>Item</th><th>Qtd</th><th>Descrição</th><th>Tipo de serviço</th><th>Unitário (R$)</th><th>Total (R$)</th></tr></thead>
                    <tbody>
                        @foreach($sheet['rows'] as $row)
                            <tr><td>{{ $row['item'] }}</td><td>{{ $row['quantity'] }}</td><td>{{ $row['description'] }}</td><td>{{ $row['type'] }}</td><td>{{ $row['price'] }}</td><td>{{ $row['total'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="pp-total"><span>Analisado criticamente por:</span><b>VALOR TOTAL</b><strong>{{ $sheet['total'] }}</strong></div>
                <div class="pp-terms">
                    <section>
                        <h3>Condições técnicas para realização dos serviços</h3>
                        <div class="pp-text pp-technical">{{ $terms['technical_scope'] ?? '' }}</div>
                    </section>
                    @foreach(['supplier_responsibilities' => 'Responsabilidades da empresa', 'customer_responsibilities' => 'Responsabilidades do cliente'] as $field => $title)
                        @if(filled($terms[$field] ?? null) && ($terms['model_type'] ?? null) === 'technical')
                            <section><h3>{{ $title }}</h3><div class="pp-text">{{ $terms[$field] }}</div></section>
                        @endif
                    @endforeach
                    <section>
                        <h3>Condições gerais</h3>
                        <div class="pp-text pp-general">{{ $sheet['conditions'] }}</div>
                    </section>
                    <section>
                        <h3>Condições comerciais</h3>
                        <div class="pp-commercial">
                            <span>Prazo de entrega:</span><b>{{ $terms['delivery_terms'] ?? '' }}</b><span>Transporte/frete:</span><b>{{ $terms['freight_terms'] ?? '' }}</b>
                            <span>Condições de pagamento:</span><b>{{ $terms['payment_terms'] ?? '' }}</b><span>Validade da proposta:</span><b>{{ $sheet['validity'] }}</b>
                        </div>
                        <div class="pp-billing">{{ $terms['billing_instructions'] ?? '' }}</div>
                        @if(filled($terms['commercial_conditions'] ?? null))<div class="pp-text">{{ $terms['commercial_conditions'] }}</div>@endif
                    </section>
                    <section>
                        <h3>Análise dos equipamentos no recebimento</h3>
                        @foreach(['Quantidade de itens em relação à proposta', 'Integridade física dos itens'] as $check)
                            <div class="pp-check"><span>{{ $check }}</span><span>☐ Conforme</span><span>☐ Não conforme</span></div>
                        @endforeach
                    </section>
                    <section>
                        <h3>Observações</h3>
                        <div class="pp-notes">{{ $terms['notes'] ?? '' }}</div>
                    </section>
                    <section class="pp-sign">
                        <h3>Autorização do cliente para execução do serviço</h3>
                        <div>☐ Autorizo　　 Nome: ______________________________　　 Assinatura: ______________________________</div>
                        <div>☐ Não autorizo</div>
                        <div>☐ Autorizado por e-mail ou ordem de compra (anexo)</div>
                        <div>☐ Autorizado por telefone em ____/____/______　 Por: _________________________</div>
                        <div>Retirado por: ______________________________　 em ____/____/______</div>
                    </section>
                </div>
            </article>
        </div></div>
    </div>
</section>

@script
<script>
    @include('filament.service-cases.sheet-layout')
</script>
@endscript
