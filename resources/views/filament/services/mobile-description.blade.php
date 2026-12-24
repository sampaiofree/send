<div class="space-y-1">
    <div>{{ $record->category?->name }} · {{ $record->execution_modes->getLabel() }} · {{ $record->billing_unit }}</div>
    <div class="lg:hidden">
        {{ $record->equipmentCompatibility() !== \App\Enums\ServiceCompatibility::Specific ? $record->equipmentCompatibility()->getLabel() : ($record->asset_type_links_count === 1 ? '1 tipo compatível' : $record->asset_type_links_count.' tipos compatíveis') }}
    </div>
    <div class="md:hidden">
        {{ $record->default_classification?->getLabel() ?? 'A confirmar' }} · {{ $record->default_price === null ? '—' : \App\Services\Proposals\ProposalTotals::format($record->default_price) }}
    </div>
    @if($record->legacy_price_pending)
        <div class="text-warning-600 dark:text-warning-400">Preço anterior pendente de classificação</div>
    @endif
</div>
