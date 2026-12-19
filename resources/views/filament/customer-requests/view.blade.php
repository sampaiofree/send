<x-filament-panels::page>
    @php
        $events = ['customer_request.created' => 'Rascunho criado', 'customer_request.updated' => 'Rascunho atualizado', 'customer_request.submitted' => 'Encaminhada ao comercial', 'customer_request.cancelled' => 'Solicitação cancelada', 'customer_request.converted' => 'Proposta criada', 'customer_request.attached' => 'Arquivo anexado'];
    @endphp
    <x-filament::section>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold break-words">{{ $request->customer->legal_name }}</h2>
            <x-filament::badge :color="$request->status->getColor()">{{ $request->status->getLabel() }}</x-filament::badge>
        </div>
        <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
            @foreach(['Atendimento' => $request->attendant->user->name.' · '.$request->created_at->timezone($timezone)->format('d/m/Y H:i'), 'Solicitante' => $request->contact?->name, 'Unidade ou instalação' => $request->location?->name, 'Prazo desejado' => $request->desired_date?->format('d/m/Y')] as $label => $value)
                <div><dt class="text-gray-500">{{ $label }}</dt><dd class="mt-1 break-words">{{ $value ?? '—' }}</dd></div>
            @endforeach
        </dl>
        @if(filled($request->notes))<p class="mt-4 text-sm whitespace-pre-line break-words">{{ $request->notes }}</p>@endif
        @if($request->cancellation_reason)<p class="mt-4 text-sm break-words"><strong>Justificativa do cancelamento</strong> · {{ $request->cancellation_reason }}</p>@endif
    </x-filament::section>
    <x-filament::section>
        <x-slot name="heading">Itens solicitados ({{ $request->items->count() }})</x-slot>
        <div class="divide-y divide-gray-200 dark:divide-white/10">
            @forelse ($request->items as $item)
                <article class="space-y-2 py-4 text-sm first:pt-0 last:pb-0">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-semibold">{{ $loop->iteration }}. {{ $item->service?->name ?? 'Serviço a identificar' }}</h3>
                        <x-filament::badge color="gray">Qtd. {{ str_replace('.', ',', rtrim(rtrim($item->quantity, '0'), '.')) }}</x-filament::badge>
                    </div>
                    @if(filled($item->description))<p class="whitespace-pre-line break-words">{{ $item->description }}</p>@endif
                    @foreach(['Equipamento' => $item->asset ? implode(' · ', array_filter($item->asset->only('internal_code', 'name', 'tag', 'serial_number'))) : $item->assetType?->name, 'Faixa de medição' => $item->measurement_range, 'Identificação / TAG' => $item->tag, 'Pontos de calibração' => $item->calibration_points, 'Local de execução' => $item->execution_location, 'Observações' => $item->notes] as $label => $value)
                        @if(filled($value))<p class="whitespace-pre-line break-words"><span class="text-gray-500">{{ $label }} · </span>{{ $value }}</p>@endif
                    @endforeach
                </article>
            @empty
                <p class="text-sm text-gray-500">Edite o rascunho para incluir itens antes de encaminhar.</p>
            @endforelse
        </div>
    </x-filament::section>
    <div class="grid gap-6 lg:grid-cols-2">
        <x-filament::section heading="Anexos">
            <div class="space-y-3 text-sm">
                @forelse($request->files as $file)
                    <div class="break-all"><x-filament::link icon="heroicon-o-arrow-down-tray" :href="route('private-files.download', ['tenant' => filament()->getTenant()->slug, 'identifier' => $file->identifier])">{{ $file->original_name }}</x-filament::link></div>
                @empty
                    <p class="text-gray-500">Nenhum arquivo anexado.</p>
                @endforelse
            </div>
        </x-filament::section>
        <x-filament::section heading="Histórico">
            <ol class="space-y-3 text-sm">
                @foreach($history as $event)
                    <li><p class="font-medium">{{ $events[$event->action] ?? 'Atualização' }}</p><p class="text-gray-500">{{ $event->name }} · {{ \Carbon\CarbonImmutable::parse($event->occurred_at)->timezone($timezone)->format('d/m/Y H:i') }}</p></li>
                @endforeach
            </ol>
        </x-filament::section>
    </div>
</x-filament-panels::page>
