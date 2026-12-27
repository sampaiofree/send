@php
    use App\Services\Proposals\ProposalTotals;

    $amounts = $serviceTotals['money'];
@endphp
<dl class="case-items-totals" data-case-items-totals aria-label="Totais dos serviços" aria-live="polite" aria-atomic="true">
    <div>
        @if(isset($proposalItemCount))
            <dt>{{ $proposalItemCount === 1 ? '1 item' : $proposalItemCount.' itens' }} ·</dt>
            <dd data-case-items-quantity>{{ $serviceTotals['quantity'] === '1' ? '1 serviço' : ($serviceTotals['quantity'] ?? 'A definir').' serviços' }}</dd>
        @else
            <dt>Quantidade total de serviços</dt>
            <dd data-case-items-quantity>{{ $serviceTotals['quantity'] ?? 'A definir' }}</dd>
        @endif
    </div>
    @if($serviceTotals['label'] !== null)
        @if($amounts && bccomp($amounts['discount_total'], '0', 2) > 0)
            <div>
                <dt>Subtotal</dt>
                <dd>{{ ProposalTotals::format($amounts['subtotal']) }}</dd>
            </div>
            <div>
                <dt>Desconto</dt>
                <dd>{{ ProposalTotals::format($amounts['discount_total']) }}</dd>
            </div>
        @endif
        <div class="case-items-grand-total">
            <dt>{{ $serviceTotals['label'] }}</dt>
            <dd data-case-items-total>{{ $amounts ? ProposalTotals::format($amounts['grand_total']) : 'A definir' }}</dd>
        </div>
    @endif
</dl>
