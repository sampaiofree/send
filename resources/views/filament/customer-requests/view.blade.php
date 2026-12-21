<x-filament-panels::page>
    @php
        $events = ['customer_request.created' => 'Rascunho criado', 'customer_request.updated' => 'Rascunho atualizado', 'customer_request.submitted' => 'Encaminhada ao comercial', 'customer_request.cancelled' => 'Solicitação cancelada', 'customer_request.converted' => 'Proposta criada', 'customer_request.linked' => 'Solicitação vinculada à proposta existente', 'customer_request.attached' => 'Arquivo anexado'];
    @endphp
    <x-filament::section compact>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold break-words">{{ $request->customer->legal_name }}</h2>
            <x-filament::badge :color="$request->status->getColor()">{{ $request->status->getLabel() }}</x-filament::badge>
        </div>
        <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
            @foreach(['Registrado por' => $request->attendant->user->name.' · '.$request->created_at->timezone($timezone)->format('d/m/Y H:i'), 'Solicitante' => $request->contact?->name, 'Unidade ou instalação' => $request->location?->name, 'Data desejada pelo cliente' => $request->desired_date?->format('d/m/Y')] as $label => $value)
                <div><dt class="text-gray-500">{{ $label }}</dt><dd class="mt-1 break-words">{{ $value ?? '—' }}</dd></div>
            @endforeach
        </dl>
        @if(filled($request->notes))<p class="mt-4 text-sm whitespace-pre-line break-words">{{ $request->notes }}</p>@endif
        @if($request->cancellation_reason)<p class="mt-4 text-sm break-words"><strong>Justificativa do cancelamento</strong> · {{ $request->cancellation_reason }}</p>@endif
    </x-filament::section>
    @if ($request->status !== \App\Enums\CustomerRequestStatus::Linked)
        @include('filament.customer-requests.items', ['items' => $request->items])
    @endif
    @if ($custody?->isNotEmpty())
        <x-filament::section heading="Recebimento de equipamentos" icon="heroicon-o-inbox-arrow-down">
            <x-slot name="afterHeader">
                <x-filament::link :href="\App\Filament\Resources\AssetCustodyEventResource::getUrl('index', ['filters' => ['customer_request_id' => ['value' => $request->id]]])">Consultar e devolver</x-filament::link>
            </x-slot>
            @if ($order = $custody->first()->first()->workOrder)
                <x-filament::link :href="\App\Filament\Resources\WorkOrderResource::getUrl('view', ['record' => $order])">{{ $order->number?->display_number ?? 'OS em rascunho #'.$order->id }}</x-filament::link>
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
            <div class="space-y-3 text-sm">
                @forelse($request->files as $file)
                    <div class="break-all"><x-filament::link icon="heroicon-o-arrow-down-tray" :href="route('private-files.download', ['tenant' => filament()->getTenant()->slug, 'identifier' => $file->identifier])">{{ $file->original_name }}</x-filament::link></div>
                @empty
                    <p class="text-gray-500">Nenhum arquivo anexado.</p>
                @endforelse
            </div>
        </x-filament::section>
        <x-filament::section heading="Histórico" icon="heroicon-o-clock" collapsible collapsed>
            <ol class="space-y-3 text-sm">
                @foreach($history as $event)
                    <li><p class="font-medium">{{ $events[$event->action] ?? 'Atualização' }}</p><p class="text-gray-500">{{ $event->name }} · {{ \Carbon\CarbonImmutable::parse($event->occurred_at)->timezone($timezone)->format('d/m/Y H:i') }}</p></li>
                @endforeach
            </ol>
        </x-filament::section>
    </div>
</x-filament-panels::page>
