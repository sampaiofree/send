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
    <x-filament::section icon="heroicon-o-queue-list" compact>
        <x-slot name="heading">Itens solicitados ({{ $request->items->count() }})</x-slot>
        <div class="divide-y divide-gray-200 dark:divide-white/10">
            @forelse ($request->items as $item)
                <article id="item-{{ $item->id }}" class="scroll-mt-24 space-y-2 py-4 text-sm first:pt-0 last:pb-0">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-semibold">{{ $loop->iteration }}. {{ $item->service?->name ?? 'Serviço a identificar' }}</h3>
                        <x-filament::badge color="gray">Qtd. {{ str_replace('.', ',', rtrim(rtrim($item->quantity, '0'), '.')) }}</x-filament::badge>
                    </div>
                    @if(filled($item->description))<p class="whitespace-pre-line break-words">{{ $item->description }}</p>@endif
                    @if($fields = $item->reportedFields())
                        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach($fields as [$label, $value])
                                <div class="min-w-0 break-words"><dt class="text-gray-500">{{ $label }}</dt><dd class="whitespace-pre-wrap">{{ $value }}</dd></div>
                            @endforeach
                        </dl>
                    @endif
                    @foreach(['Equipamento' => $item->equipment_label ?? ($item->asset ? implode(' · ', array_filter($item->asset->only('internal_code', 'name', 'tag', 'serial_number'))) : $item->assetType?->name), 'Faixa informada na solicitação original' => $item->measurement_range, 'TAG do equipamento' => $item->tag, 'Pontos de calibração' => $item->calibration_points, 'Local solicitado para o serviço' => $item->execution_location, 'Observações técnicas do item' => $item->notes] as $label => $value)
                        @if(filled($value))<p class="whitespace-pre-line break-words"><span class="text-gray-500">{{ $label }} · </span>{{ $value }}</p>@endif
                    @endforeach
                </article>
            @empty
                <p class="text-sm text-gray-500">Edite o rascunho para incluir itens antes de encaminhar.</p>
            @endforelse
        </div>
    </x-filament::section>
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
