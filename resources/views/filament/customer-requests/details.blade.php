@use('App\Enums\ServiceClassification')
@use('App\Filament\Resources\CustomerRequestResource')
@use('App\Services\PlannedMode')
@use('App\Services\Proposals\ProposalTotals')
@php
    $central = \App\Models\ServiceCase::enabled();
    $status = $central ? $request->status->forCase() : $request->status;
@endphp
<x-filament::section compact>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-semibold break-words">{{ ($inCase ?? false) ? 'Solicitação do cliente' : $request->customer->legal_name }}</h2>
        <x-filament::badge :color="$status->getColor()">{{ $status->getLabel() }}</x-filament::badge>
    </div>
    <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
        @foreach(['Registrado por' => $request->attendant->user->name.' · '.$request->created_at->timezone($timezone)->format('d/m/Y H:i'), 'Solicitante' => $request->contact?->name, 'Unidade ou instalação' => $request->location?->name, 'Data desejada pelo cliente' => $request->desired_date?->format('d/m/Y')] as $label => $value)
            @continue($central && $label === 'Data desejada pelo cliente')
            <div><dt class="text-gray-500 dark:text-gray-400">{{ $label }}</dt><dd class="mt-1 break-words">{{ $value ?? '—' }}</dd></div>
        @endforeach
    </dl>
    @if(filled($request->notes))
        <h3 class="mt-4 text-sm font-semibold">{{ CustomerRequestResource::INTERNAL_NOTES_LABEL }}</h3>
        <p class="mt-1 text-sm whitespace-pre-line wrap-anywhere">{{ $request->notes }}</p>
    @endif
    @if($request->cancellation_reason)<p class="mt-4 text-sm break-words"><strong>Justificativa do cancelamento</strong> · {{ $request->cancellation_reason }}</p>@endif
</x-filament::section>
@if ($request->status !== \App\Enums\CustomerRequestStatus::Linked)
    @php
        $items = $request->items;
    @endphp
    <x-filament::section icon="heroicon-o-inbox" compact>
        <x-slot name="heading">Itens solicitados ({{ $items->count() }})</x-slot>
        @if ($items->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $central ? 'Nenhum item registrado nesta solicitação.' : 'Edite o rascunho para incluir itens antes de encaminhar.' }}</p>
        @else
            @php
                $commercial = Gate::allows('create', \App\Models\Proposal::class);
            @endphp
            <div class="send-request-summary">
                <table aria-label="Itens solicitados">
                    <thead>
                        <tr>
                            <th scope="col" class="item-number">Nº</th>
                            <th scope="col">O que o cliente pediu?</th>
                            <th scope="col">Equipamento</th>
                            <th scope="col">Tipo de equipamento</th>
                            <th scope="col" class="item-quantity">Qtd.</th>
                            <th scope="col">Serviço</th>
                            @if ($commercial)
                                <th scope="col" class="item-price">Preço sugerido</th>
                                <th scope="col" class="item-price">Valor negociado</th>
                                <th scope="col" class="item-price">Valor total</th>
                            @endif
                            <th scope="col">Observação</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $item)
                            @php
                                $number = str_pad($loop->iteration, 2, '0', STR_PAD_LEFT);
                                $quantity = str_replace('.', ',', rtrim(rtrim($item->quantity, '0'), '.'));
                                [$type, $equipment] = $item->equipmentLabels();
                                $prices = [];
                                if ($commercial) {
                                    $unit = $item->negotiated_price ?? $item->suggested_price;
                                    $prices = [
                                        'Preço sugerido' => $item->suggested_price !== null ? ProposalTotals::format($item->suggested_price) : '—',
                                        'Valor negociado' => $item->negotiated_price !== null ? ProposalTotals::format($item->negotiated_price) : '—',
                                        'Valor total' => $unit !== null ? ProposalTotals::format(ProposalTotals::line($item->quantity, $unit, '0')['line_total']) : '—',
                                    ];
                                }
                                $mode = PlannedMode::resolve($item->service?->execution_modes, $request->default_mode, $item->planned_mode);
                                $instructions = array_filter([
                                    ...$item->reportedFields(),
                                    ['Faixa informada na solicitação original', $item->measurement_range],
                                    ['Pontos de calibração', $item->calibration_points],
                                    ['Local solicitado para o serviço', $mode === 'field' ? ($item->location?->name ?? $request->location?->name ?? 'A definir') : null],
                                    ['Local informado originalmente', $item->execution_location],
                                ], fn ($field) => filled($field[1]));
                            @endphp
                            <tr id="item-{{ $item->id }}" wire:key="request-item-{{ $item->id }}">
                                <th scope="row" class="item-number">{{ $number }}</th>
                                <td data-label="O que o cliente pediu?">{{ $item->description ?? '—' }}</td>
                                <td data-label="Equipamento">{{ $equipment ?? '—' }}</td>
                                <td data-label="Tipo de equipamento">{{ $type ?? 'A identificar' }}</td>
                                <td data-label="Qtd." class="item-quantity">{{ $quantity }}</td>
                                <td data-label="Serviço">{{ $item->service?->name ?? 'A identificar' }}
                                    @if ($item->service_id)
                                        <div class="text-xs text-gray-500 dark:text-gray-400">Classificação prevista · {{ ServiceClassification::tryFrom($item->classification_hint ?? '')?->getLabel() ?? 'A confirmar' }}</div>
                                    @endif
                                </td>
                                @foreach ($prices as $label => $amount)
                                    <td data-label="{{ $label }}" class="item-price">{{ $amount }}</td>
                                @endforeach
                                <td data-label="Observação">{{ $item->notes ?? '—' }}</td>
                            </tr>
                            @if ($instructions)
                                <tr class="item-instructions" wire:key="request-instructions-{{ $item->id }}">
                                    <td colspan="{{ $commercial ? 10 : 7 }}">
                                        <dl aria-label="Instruções do item {{ $number }}">
                                            @foreach ($instructions as [$label, $value])
                                                <div>
                                                    <dt>{{ $label }}</dt>
                                                    <dd>{{ $value }}</dd>
                                                </div>
                                            @endforeach
                                        </dl>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
@endif
