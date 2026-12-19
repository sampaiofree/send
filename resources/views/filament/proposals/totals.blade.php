<div class="grid items-center gap-4 rounded-lg bg-gray-50 p-4 sm:grid-cols-3 dark:bg-white/5" aria-live="polite">
    @foreach(['subtotal' => 'Subtotal', 'discount_total' => 'Descontos', 'grand_total' => 'Valor total'] as $key => $label)
        <div class="{{ $key === 'grand_total' ? 'sm:text-right' : '' }}">
            <p class="text-sm text-gray-500">{{ $label }}</p>
            <p class="{{ $key === 'grand_total' ? 'text-xl font-semibold text-primary-600' : 'font-semibold' }}">{{ $totals ? \App\Services\Proposals\ProposalTotals::format($totals[$key]) : '—' }}</p>
        </div>
    @endforeach
</div>
