@php
    use App\Enums\PermissionKey;
    use App\Services\Customers\TaxIdentifier;

    $issuer = $sheet['issuer'];
    $revision = $released ?? $plan;
    $needsPlanning = $order && !$released && (!$order->coordinator_membership_id || blank($revision->scope));
@endphp
<section class="proposal-view" aria-label="Ordem de serviço do atendimento">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-lg font-semibold">Ordem de serviço</h2>
            @if($order)
                <x-filament::badge :color="$order->operational_status->getColor()">Revisão {{ $revision->displayNumber() }} · {{ $order->operational_status->getLabel() }}</x-filament::badge>
            @else
                <x-filament::badge color="gray">Prévia</x-filament::badge>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="min-h-11 cursor-pointer px-2 text-sm font-medium text-gray-600 underline-offset-4 hover:underline dark:text-gray-300" data-sheet-zoom aria-pressed="false" wire:ignore>Ampliar</button>
            @if($edit['order'])
                <x-filament::button tag="a" :href="$edit['order']" color="gray" icon="heroicon-o-pencil-square" :aria-label="$needsPlanning ? 'Completar planejamento' : 'Editar planejamento'">
                    {{ $needsPlanning ? 'Completar' : 'Editar' }}<span class="hidden sm:inline"> planejamento</span>
                </x-filament::button>
            @endif
            @if($order && $case->isOpen() && Gate::allows('cancel', $order))
                <x-filament-actions::group :actions="[$this->cancelOrderAction]" label="Mais opções da OS" icon="heroicon-m-ellipsis-vertical" color="gray" icon-button />
            @endif
            @if(!$order && $case->isOpen())
                @can(PermissionKey::WorkOrdersRelease->value)
                    <x-filament::button disabled icon="heroicon-m-check-circle" aria-describedby="os-pending">Gerar OS</x-filament::button>
                @endcan
            @elseif($order && !$released)
                {{ $this->releaseAction }}
            @endif
        </div>
    </div>
    @if($order?->operational_status === \App\Enums\WorkOrderStatus::Cancelled)
        <p class="mb-4 text-sm" role="status">OS cancelada em {{ $order->cancelled_at->timezone($zone)->format('d/m/Y H:i') }}. A execução está interrompida.
            @can(PermissionKey::WorkOrdersCancel->value) {{ $order->cancellation_reason }} @endcan
        </p>
    @elseif(!$order && $case->isOpen())
        <div id="os-pending" role="status" class="mb-4 flex gap-3 rounded-lg bg-warning-50 p-4 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-200">
            <x-filament::icon icon="heroicon-o-clock" class="size-5 shrink-0" />
            <div>
                <strong>{{ match ($working?->displayStatus()) {
                    'expired' => 'Proposta vencida',
                    'rejected' => 'Proposta recusada',
                    default => 'Aguardando aprovação da proposta',
                } }}</strong>
                <p>A ordem de serviço poderá ser gerada após a aprovação da proposta pelo cliente.</p>
            </div>
        </div>
    @elseif($needsPlanning)
        <div role="status" class="mb-4 rounded-lg bg-warning-50 p-3 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-200">
            Confira o responsável e o escopo antes de gerar a OS.
        </div>
    @endif
    <div class="proposal-scroll" tabindex="0" aria-label="Folhas da ordem de serviço">
        <div class="overflow-clip" wire:ignore><div class="proposal-sheets">
            <article class="proposal-paper order-paper" data-rows="20" data-row-height="16.8" data-details="5">
                <header>
                    @include('filament.service-cases.sheet-brand')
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
                        <span>Local:</span><b>{{ $sheet['location'] }}</b><span>Análise crítica por:</span><b></b>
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
        </div></div>
    </div>
</section>
@script
<script>
    @include('filament.service-cases.sheet-layout')
</script>
@endscript
