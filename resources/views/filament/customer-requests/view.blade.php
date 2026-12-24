<x-filament-panels::page>
    @php
        $events = ['customer_request.created' => 'Rascunho criado', 'customer_request.updated' => 'Rascunho atualizado', 'customer_request.submitted' => 'Encaminhada ao comercial', 'customer_request.cancelled' => 'Solicitação cancelada', 'customer_request.converted' => 'Proposta criada', 'customer_request.linked' => 'Solicitação vinculada à proposta existente', 'customer_request.attached' => 'Arquivo anexado'];
    @endphp
    @include('filament.customer-requests.details')
    @if ($custody?->isNotEmpty())
        <x-filament::section heading="Recebimento de equipamentos" icon="heroicon-o-inbox-arrow-down">
            <x-slot name="afterHeader">
                <x-filament::link :href="\App\Filament\Resources\AssetCustodyEventResource::forSource($request)">Consultar e devolver</x-filament::link>
            </x-slot>
            @if ($order = $custody->first()->first()->workOrder)
                <x-filament::link :href="\App\Filament\Resources\WorkOrderResource::getUrl('view', ['record' => $order])">{{ $order->number?->display_number ?? 'OS · '.$order->operational_status->getLabel() }}</x-filament::link>
            @endif
            <div class="divide-y divide-gray-200 dark:divide-white/10">
                @foreach ($custody as $movements)
                    @php($latest = $movements->first())
                    <details class="py-3 text-sm">
                        <summary class="cursor-pointer break-words">
                            {{ implode(' · ', array_filter(\Illuminate\Support\Arr::only($latest->asset_snapshot, ['internal_code', 'name', 'tag', 'serial_number']))) }}
                            <x-filament::badge class="inline-flex" :color="$latest->event_type->getColor()">{{ $latest->event_type->getLabel() }}</x-filament::badge>
                        </summary>
                        <div class="mt-4">@include('filament.custody.history', ['events' => $movements])</div>
                    </details>
                @endforeach
            </div>
        </x-filament::section>
    @endif
    <div class="grid gap-6 lg:grid-cols-2">
        <x-filament::section collapsible heading="Anexos" icon="heroicon-o-paper-clip">
            @include('filament.customer-requests.attachments')
        </x-filament::section>
        <x-filament::section heading="Histórico" icon="heroicon-o-clock" collapsible collapsed>
            <ol class="space-y-3 text-sm">
                @foreach($history as $event)
                    <li><p class="font-medium">{{ $events[$event->action] ?? 'Atualização' }}</p><p class="text-gray-500 dark:text-gray-400">{{ $event->name }} · {{ \Carbon\CarbonImmutable::parse($event->occurred_at)->timezone($timezone)->format('d/m/Y H:i') }}</p></li>
                @endforeach
            </ol>
        </x-filament::section>
    </div>
</x-filament-panels::page>
