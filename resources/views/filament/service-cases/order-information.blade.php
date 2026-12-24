@php
    use App\Filament\Resources\ServiceCaseResource;
    use App\Filament\Resources\WorkOrderResource\Pages\EditWorkOrder;

    $snapshot = $revision->snapshot;
    $summary = ['caseId' => $case->id, 'rows' => array_slice($sheet['rows'], 0, 3), 'count' => count($sheet['rows'])];
@endphp
<div class="grid min-w-0 gap-5">
    @if($edit['order'])
        @livewire(EditWorkOrder::class, ['orderCaseId' => $case->id, 'orderSummary' => $summary, 'record' => $order->id], key('order-plan-'.$order->id))
    @else
        <x-filament::section compact heading="Planejamento operacional" icon="heroicon-o-calendar-days">
            <dl class="grid gap-4 text-sm sm:grid-cols-2 xl:grid-cols-4">
                @foreach([
                    'Coordenador da OS' => $snapshot ? $snapshot['coordinator'] : $order->coordinator?->user->name,
                    'Início previsto' => $day($revision->expected_start_date),
                    'Entrega prevista' => $day($revision->expected_delivery_date),
                    'Pedido do cliente' => $revision->purchase_order_reference,
                    'Origem do atendimento' => $snapshot['direct_reason'] ?? $order->direct_reason,
                    'Referência da solicitação' => $order->customer_request,
                ] as $label => $value)
                    <div class="min-w-0 wrap-anywhere">
                        <dt class="text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                        <dd class="mt-1 font-medium">{{ filled($value) ? $value : '—' }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-filament::section>
        @include('filament.service-cases.order-items', $summary)
        @if(filled($revision->notes))
            <x-filament::section compact heading="Observações">
                <p class="text-sm whitespace-pre-line wrap-anywhere">{{ $revision->notes }}</p>
            </x-filament::section>
        @endif
    @endif
    @if($terms)
        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
            <p>Aceite comercial · Revisão {{ $terms['revision'] }}
                @if(filled($terms['delivery_terms'])) · Prazo informado na proposta — {{ $terms['delivery_terms'] }} @endif
            </p>
            @if($proposal)
                <x-filament::link :href="ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'documentos'])">Ver documentos</x-filament::link>
            @endif
        </div>
    @endif
</div>
