<x-filament-panels::page>
    @php
        $date = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->format('d/m/Y') : null;
        $pending = array_keys(array_filter(['responsável' => !$plan['coordinator'], 'escopo' => blank($plan['scope']), 'itens' => !$plan['items']]));
    @endphp
    <x-filament::section>
        <x-slot name="heading">Ordem de serviço direta · Revisão 00</x-slot>
        <x-slot name="afterHeader">
            <x-filament::badge :color="$draft ? 'warning' : 'success'">{{ $draft ? 'Rascunho' : 'Liberada' }}</x-filament::badge>
        </x-slot>
        <x-slot name="description">
            @if($draft)
                O rascunho não autoriza a execução. {{ $pending ? 'Para liberar, complete o planejamento com '.implode(', ', $pending).'.' : 'Confira o planejamento antes de registrar a autorização.' }}
            @else
                Liberada por {{ $plan['released_by'] }} em {{ \Carbon\CarbonImmutable::parse($plan['released_at'])->setTimezone($plan['tenant']['timezone'])->format('d/m/Y H:i') }}. Revisão preservada para consulta.
            @endif
        </x-slot>
        <dl class="grid gap-5 text-sm sm:grid-cols-2 lg:grid-cols-3">
            @foreach (['Cliente' => $plan['customer']['legal_name'], 'Contato solicitante' => $plan['contact']['name'] ?? null, 'Endereço ou instalação' => $plan['location']['name'] ?? null, 'Responsável' => $plan['coordinator'], 'Início previsto' => $date($plan['expected_start_date']), 'Entrega prevista' => $date($plan['expected_delivery_date']), 'Pedido do cliente' => $plan['purchase_order_reference'], 'Justificativa da OS direta' => $plan['direct_reason'], 'Escopo do serviço' => $plan['scope'], 'Observações' => $plan['notes']] as $label => $value)
                @continue($label === 'Observações' && blank($value))
                <div class="min-w-0"><dt class="text-gray-500">{{ $label }}</dt><dd class="mt-1 font-medium whitespace-pre-line wrap-anywhere">{{ $value ?: '—' }}</dd></div>
            @endforeach
        </dl>
    </x-filament::section>
    <x-filament::section heading="Itens e serviços">
        <div class="divide-y divide-gray-200 text-sm">
            @forelse($plan['items'] as $item)
                <div class="grid gap-3 py-4 first:pt-0 last:pb-0 sm:grid-cols-2 lg:grid-cols-3">
                    <div class="wrap-anywhere"><strong>{{ $item['service']['name'] }}</strong>
                        <p class="mt-1 text-gray-500">{{ \App\Enums\ServiceExecutionMode::from($item['planned_mode'])->getLabel() }} · {{ $item['location']['name'] ?? 'Local a definir' }}</p>
                    </div>
                    <div class="wrap-anywhere">{{ str_replace('.', ',', rtrim(rtrim($item['quantity'], '0'), '.')) }} × {{ $item['type']['name'] ?? $item['service']['billing_unit'] }}
                        <p class="mt-1 text-gray-500">{{ $item['asset'] ? implode(' · ', array_filter([$item['asset']['internal_code'], $item['asset']['name'], $item['asset']['tag'], $item['asset']['serial_number']])) : ($item['type'] ? 'Quantidade por tipo' : 'Sem equipamento') }}</p>
                    </div>
                    <div class="whitespace-pre-line wrap-anywhere">{{ $item['description'] !== $item['service']['name'] ? $item['description'] : '' }} {{ $item['notes'] }}</div>
                </div>
            @empty
                <p class="text-gray-500">Nenhum item planejado.</p>
            @endforelse
        </div>
    </x-filament::section>
    @unless($draft)
        @php($approval = $plan['authorization'])
        <x-filament::section heading="Autorização operacional">
            <p class="text-sm wrap-anywhere">{{ $approval['authorized_by_name'] }} · {{ \App\Actions\WorkOrders\ReleaseWorkOrder::METHODS[$approval['method']] }} · {{ $approval['reference'] }}</p>
            <p class="mt-1 text-sm text-gray-500">Autorização em {{ \Carbon\CarbonImmutable::parse($approval['occurred_at'])->setTimezone($plan['tenant']['timezone'])->format('d/m/Y H:i') }} para o escopo desta revisão.</p>
        </x-filament::section>
    @endunless
</x-filament-panels::page>
