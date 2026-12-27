<div class="space-y-4">
    @forelse($movements as $movement)
        <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $movement->occurred_at->timezone(app(\App\Services\Tenancy\TenantContext::class)->tenant()->timezone)->format('d/m/Y H:i') }} · {{ $movement->actor?->user?->name }}</p>
            @foreach(['previous_location' => 'Origem', 'new_location' => 'Destino'] as $field => $label)
                @php($location = $movement->{$field})
                @php($parts = array_filter([$location['installation']['name'] ?? null, \App\Services\Locations\AssetLocation::detail($location ?? [])], filled(...)))
                <p><strong>{{ $label }}</strong> {{ $parts ? implode(' / ', $parts) : 'Sem localização' }}</p>
            @endforeach
            @if($movement->reason)<p class="text-sm">{{ $movement->reason }}</p>@endif
        </div>
    @empty
        <p class="text-sm text-gray-500 dark:text-gray-400">Nenhuma movimentação registrada.</p>
    @endforelse
</div>
