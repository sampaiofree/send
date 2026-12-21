<div class="space-y-1">
    <div>{{ $record->category?->name }} · {{ $record->execution_modes->getLabel() }} · {{ $record->billing_unit }}</div>
    <div class="lg:hidden">
        {{ $record->compatibility_mode === \App\Enums\ServiceCompatibility::All ? 'Sem restrição de tipo' : ($record->asset_type_links_count === 1 ? '1 tipo compatível' : $record->asset_type_links_count.' tipos compatíveis') }}
    </div>
    @if($record->suggested_price !== null)
        <div class="md:hidden">R$ {{ number_format((float) $record->suggested_price, 2, ',', '.') }}</div>
    @endif
</div>
