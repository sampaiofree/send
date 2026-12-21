<div class="md:hidden">
    {{ $order->number?->display_number ?? 'Sem número' }}
    @if ($delivery = $order->currentPlanningRevision->expected_delivery_date)
        <p>Entrega {{ \Carbon\CarbonImmutable::parse($delivery)->format('d/m/Y') }}</p>
    @endif
</div>
{{ $order->currentPlanningRevision->purchase_order_reference }}
