@use('App\Filament\Resources\AssetResource')
@php
    $today = now($timezone)->startOfDay();
    $number = static fn (int $value) => number_format($value, 0, ',', '.');
    $summary = [
        'inside' => ['Na empresa', 'Recebidos e ainda não devolvidos, por ordem de entrada.', 'heroicon-o-building-office-2'],
        'received_today' => ['Entradas hoje', 'Equipamentos recebidos hoje, mesmo que já tenham saído.', 'heroicon-o-arrow-down-tray'],
        'returned_today' => ['Saídas hoje', 'Equipamentos devolvidos hoje, mesmo que tenham voltado.', 'heroicon-o-arrow-up-tray'],
    ];
    $movement = [
        'total' => ['Cadastrados', 'Todos os equipamentos dos clientes, inclusive os que nunca entraram na empresa.'],
        'awaiting_receipt' => ['Aguardando recebimento', 'Vinculados a serviços de laboratório, ainda sem entrada no atendimento.'],
        'awaiting_return' => ['Aguardando devolução', 'Liberados para devolução e ainda na empresa.'],
        'returned' => ['Entregues', 'Equipamentos cuja última movimentação foi a devolução ao cliente.'],
    ];
    $services = [
        'awaiting_execution' => ['Aguardando execução', 'Equipamentos na empresa com serviço a iniciar.'],
        'in_progress' => ['Em execução', 'Equipamentos na empresa com serviço em andamento.'],
        'awaiting_certification' => ['Aguardando certificação', 'Equipamentos na empresa com serviço executado e publicação pendente.'],
        'certified' => ['Certificados', 'Equipamentos na empresa com certificado publicado e sem outra publicação pendente na OS.'],
    ];
    [$label, $description] = ($summary + $movement + $services)[$metric];
@endphp
<x-filament-panels::page>
    @if ($demo)
        @include('filament.components.demonstration')
    @endif
    <div class="asset-movement" wire:key="movement-{{ $demo ? 'demo' : 'live' }}">
        <div class="movement-summary" role="group" aria-label="Movimentação física">
            @foreach ($summary as $key => [$title, , $icon])
                <button type="button" data-metric="{{ $key }}" wire:click="selectMetric('{{ $key }}')"
                    wire:loading.attr="disabled" aria-pressed="{{ $metric === $key ? 'true' : 'false' }}" aria-controls="movement-results">
                    <x-filament::icon :icon="$icon" aria-hidden="true" class="size-5 shrink-0" />
                    <span>{{ $title }}</span>
                    <strong>{{ $number($counts[$key]) }}</strong>
                </button>
            @endforeach
        </div>

        <div class="movement-filters">
            @foreach (['Equipamentos' => $movement, 'Serviços na empresa' => $services] as $group => $filters)
                <div role="group" aria-label="{{ $group }}">
                    <h2>{{ $group }}</h2>
                    @foreach ($filters as $key => [$title])
                        <button type="button" data-metric="{{ $key }}" wire:click="selectMetric('{{ $key }}')"
                            wire:loading.attr="disabled" aria-pressed="{{ $metric === $key ? 'true' : 'false' }}" aria-controls="movement-results">
                            <span>{{ $title }}</span>
                            <strong>{{ $number($counts[$key]) }}</strong>
                        </button>
                    @endforeach
                </div>
            @endforeach
            <p>Cada equipamento conta uma vez por indicador e pode aparecer em mais de um.</p>
        </div>

        <section id="movement-results" aria-labelledby="movement-heading">
            <div class="movement-toolbar">
                <div role="status">
                    <h2 id="movement-heading">
                        {{ $metric === 'inside' ? 'Equipamentos na empresa' : $label }}
                        <span>({{ $number($demo ? $counts[$metric] : $assets->total()) }})</span>
                    </h2>
                    <p>{{ $description }}</p>
                </div>
                @if ($demo)
                    <p class="sm:text-end">A tabela mostra apenas alguns exemplos.</p>
                @else
                    <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass" inline-prefix>
                        <x-filament::input data-movement-search type="search" wire:model.live.debounce.400ms="search" maxlength="100"
                            aria-label="Buscar por equipamento, cliente, TAG, série ou código" placeholder="Buscar por item ou cliente" />
                    </x-filament::input.wrapper>
                @endif
            </div>
            <div wire:loading.delay role="status" class="px-4 pb-3">
                <x-filament::loading-indicator class="inline-block size-4 align-middle" /> Atualizando equipamentos…
            </div>
            @if ($assets->isNotEmpty())
                <table aria-labelledby="movement-heading">
                    <thead>
                        <tr>
                            <th scope="col">Equipamento</th>
                            <th scope="col">Cliente</th>
                            <th scope="col">Movimentação física</th>
                            <th scope="col">Situação atual</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($assets as $asset)
                            @php
                                $inside = filled($asset->movement_type) && $asset->movement_type !== 'returned';
                                $received = $asset->received_at?->setTimezone($timezone);
                                $returned = $asset->returned_at?->setTimezone($timezone);
                                $details = array_filter([
                                    $asset->internal_code,
                                    filled($asset->tag) ? 'TAG '.$asset->tag : null,
                                    filled($asset->serial_number) ? 'Série '.$asset->serial_number : null,
                                ]);
                            @endphp
                            <tr wire:key="movement-{{ $asset->id }}" data-movement-asset="{{ $asset->id }}">
                                <th scope="row">
                                    @if ($demo)
                                        <strong>{{ $asset->name }}</strong>
                                    @else
                                        <x-filament::link :href="AssetResource::getUrl('view', ['record' => $asset])" weight="semibold">
                                            {{ filled($asset->name) ? $asset->name : $asset->assetType->name }}
                                        </x-filament::link>
                                    @endif
                                    <span class="movement-detail">{{ implode(' · ', $details) }}</span>
                                </th>
                                <td>
                                    {{ $asset->customer->legal_name }}
                                    @if (isset($caseLinks[$asset->case_id]))
                                        <span class="movement-detail">
                                            <x-filament::link :href="$caseLinks[$asset->case_id]" size="xs">Atendimento #{{ $asset->case_number }}</x-filament::link>
                                        </span>
                                    @endif
                                </td>
                                <td class="movement-dates">
                                    @if ($metric === 'awaiting_receipt')
                                        Sem entrada neste atendimento
                                    @elseif (! $received)
                                        Sem entrada registrada
                                    @else
                                        <div>Entrada {{ $received->format('d/m/Y H:i') }}</div>
                                        @if ($inside)
                                            @php($days = (int) $received->startOfDay()->diffInDays($today))
                                            <span class="movement-detail">{{ match ($days) { 0 => 'Hoje', 1 => 'Ontem', default => 'Há '.$days.' dias' } }}</span>
                                        @endif
                                        @if ($returned && (! $inside || $metric === 'returned_today'))
                                            <div>{{ $inside ? 'Saída anterior' : 'Saída' }} {{ $returned->format('d/m/Y H:i') }}</div>
                                        @endif
                                    @endif
                                </td>
                                <td>
                                    <x-filament::badge class="w-fit" :color="$inside ? 'primary' : 'gray'">
                                        {{ $inside ? 'Na empresa' : $asset->movement_reason }}
                                    </x-filament::badge>
                                    @if ($inside)
                                        <span class="movement-reason">{{ $asset->movement_reason }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="movement-empty" role="status">
                    <x-filament::icon icon="heroicon-o-inbox" class="size-7" aria-hidden="true" />
                    @if (filled($search))
                        Nenhum equipamento encontrado nesta seleção.
                        <x-filament::link tag="button" wire:click="$set('search', '')">Limpar busca</x-filament::link>
                    @elseif (! $counts['total'])
                        Nenhum equipamento cadastrado nesta empresa.
                    @elseif ($metric === 'inside')
                        Nenhum equipamento na empresa neste momento.
                    @else
                        Nenhum equipamento nesta seleção.
                    @endif
                </div>
            @endif
            @if (! $demo && $assets->hasPages())
                <x-filament::pagination :paginator="$assets" :loading-targets="['selectMetric', 'search']" />
            @endif
        </section>
    </div>
</x-filament-panels::page>
