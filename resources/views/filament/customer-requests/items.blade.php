@use('App\Services\Proposals\ProposalTotals')
<x-filament::section icon="heroicon-o-inbox" compact>
    <x-slot name="heading">Itens solicitados ({{ $items->count() }})</x-slot>
    @if ($items->isEmpty())
        <p class="text-sm text-gray-500">Edite o rascunho para incluir itens antes de encaminhar.</p>
    @else
        @php
            $commercial = Gate::allows('create', \App\Models\Proposal::class);
            $details = [];
        @endphp
        <div x-data="{ selectedItem: null }">
            <div class="send-request-summary">
                <table aria-label="Itens solicitados">
                    <thead>
                        <tr>
                            <th scope="col" class="item-number">Nº</th>
                            <th scope="col">O que o cliente pediu?</th>
                            <th scope="col" class="item-equipment">Equipamento</th>
                            <th scope="col" class="item-quantity">Qtd.</th>
                            <th scope="col" class="item-service">Serviço</th>
                            @if ($commercial)
                                <th scope="col" class="item-price">Preço sugerido</th>
                                <th scope="col" class="item-price">Valor negociado</th>
                                <th scope="col" class="item-price">Valor total</th>
                            @endif
                            <th scope="col" class="item-notes">Observação</th>
                            <th scope="col" class="item-actions">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $item)
                            @php
                                $number = str_pad($loop->iteration, 2, '0', STR_PAD_LEFT);
                                $service = $item->service?->name ?? 'Serviço a identificar';
                                $equipment = $item->equipment_label ?? ($item->asset
                                    ? implode(' · ', array_filter($item->asset->only('internal_code', 'name', 'tag', 'serial_number'), filled(...)))
                                    : $item->assetType?->name);
                                $quantity = str_replace('.', ',', rtrim(rtrim($item->quantity, '0'), '.'));
                                $prices = [];
                                if ($commercial) {
                                    $unit = $item->negotiated_price ?? $item->suggested_price;
                                    $prices = [
                                        ['Preço sugerido', $item->suggested_price !== null ? ProposalTotals::format($item->suggested_price) : '—'],
                                        ['Valor negociado', $item->negotiated_price !== null ? ProposalTotals::format($item->negotiated_price) : '—'],
                                        ['Valor total', $unit !== null ? ProposalTotals::format(ProposalTotals::line($item->quantity, $unit, '0')['line_total']) : '—'],
                                    ];
                                }
                                $details[$number] = [
                                    ...$prices,
                                    ['O que o cliente pediu?', $item->description],
                                    ['Quantidade', $quantity],
                                    ['Serviço', $service],
                                    ['Equipamento', $equipment],
                                    ...$item->reportedFields(),
                                    ['Faixa informada na solicitação original', $item->measurement_range],
                                    ['TAG do equipamento', $item->tag],
                                    ['Pontos de calibração', $item->calibration_points],
                                    ['Local solicitado para o serviço', $item->execution_location],
                                    ['Observações técnicas do item', $item->notes],
                                ];
                            @endphp
                            <tr id="item-{{ $item->id }}" wire:key="request-item-{{ $item->id }}">
                                <th scope="row" class="item-number">{{ $number }}</th>
                                <td class="truncate font-medium">
                                    @if (filled($item->description))
                                        {{ $item->description }}
                                    @else
                                        <span class="item-empty">—</span><span class="item-fallback">{{ $service }}</span>
                                    @endif
                                </td>
                                <td class="item-equipment truncate" title="{{ $equipment }}">{{ filled($equipment) ? $equipment : '—' }}</td>
                                <td class="item-quantity">{{ $quantity }}</td>
                                <td class="item-service truncate" title="{{ $service }}">{{ $item->service?->name ?? 'A identificar' }}</td>
                                @foreach ($prices as [$label, $amount])
                                    <td class="item-price">{{ $amount }}</td>
                                @endforeach
                                <td class="item-notes truncate" title="{{ $item->notes }}">{{ $item->notes ?? '—' }}</td>
                                <td class="item-actions">
                                    <x-filament::button outlined icon="heroicon-o-eye" aria-label="Detalhes do item {{ $number }}"
                                        x-on:click="selectedItem = '{{ $number }}'; $dispatch('open-modal', { id: 'request-item-details' })">
                                        <span>Detalhes</span>
                                    </x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-filament::modal id="request-item-details" slide-over width="xl" sticky-header>
                <x-slot name="heading">Detalhes do item <span x-text="selectedItem"></span></x-slot>
                @foreach ($details as $number => $fields)
                    <dl x-show="selectedItem === '{{ $number }}'" class="space-y-4 text-sm">
                        @foreach ($fields as [$label, $value])
                            @if (filled($value))
                                <div class="wrap-anywhere">
                                    <dt class="text-gray-500">{{ $label }}</dt>
                                    <dd class="mt-1 whitespace-pre-wrap">{{ $value }}</dd>
                                </div>
                            @endif
                        @endforeach
                    </dl>
                @endforeach
            </x-filament::modal>
        </div>
    @endif
</x-filament::section>
