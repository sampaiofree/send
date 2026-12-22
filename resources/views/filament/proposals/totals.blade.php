<section {{ $getExtraAttributeBag() }} class="send-proposal-totals flex flex-wrap items-center gap-x-6 gap-y-2 rounded-xl border border-primary-100 bg-white px-4 py-3 text-sm dark:border-primary-700 dark:bg-gray-900" aria-live="polite" aria-label="Resumo financeiro">
    <h2 class="flex items-center gap-2 font-semibold"><x-filament::icon icon="heroicon-o-calculator" class="size-5 text-primary-500 dark:text-primary-300"/> Resumo financeiro</h2>
    @foreach(['subtotal' => 'Subtotal', 'discount_total' => 'Descontos', 'grand_total' => 'Valor total'] as $key => $label)
        <div @class(['flex flex-wrap items-baseline gap-x-2 tabular-nums', 'sm:ms-auto font-semibold text-primary-600 dark:text-primary-300' => $key === 'grand_total', 'text-gray-600 dark:text-gray-300' => $key !== 'grand_total'])>
            {{ $label }}
            <span @class(['text-lg' => $key === 'grand_total'])>{{ $totals ? \App\Services\Proposals\ProposalTotals::format($totals[$key]) : '—' }}</span>
        </div>
    @endforeach
</section>
