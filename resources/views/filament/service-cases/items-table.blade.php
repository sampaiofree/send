@php
    use App\Filament\Resources\ServiceCaseResource;
    use App\Filament\Support\CaseItemRows;
    use App\Models\CustomerRequest;
    use App\Models\Proposal;
    use App\Services\Proposals\ProposalTotals;

    $inSummary ??= false;
    if ($editable) {
        $field = $editor->form->getComponentByStatePath('items');
        $lines = $editor->itemBaseline['items'] ?? [];
        $defaultMode = $editor->itemBaseline['default_mode'] ?? null;
    }
    $isRequest = $source instanceof CustomerRequest;
    $itemCase = $editable ? $this->editingCase() : $case;
    $serviceTotals = CaseItemRows::totals($lines, $source, $itemCase);
    $showPrices = $serviceTotals['label'] !== null;
    if ($isRequest && $editable) {
        $requestItems = $source->items->keyBy('id');
        foreach ($lines as $key => $line) {
            $lines[$key]['classification_hint'] = $requestItems->get($line['id'])?->classification_hint;
        }
    }
    $showPlace = !$isRequest && $itemCase?->work_order_id;
    $locationDefaults = match (true) {
        $editable => $editor->itemBaseline,
        $isRequest => $source->only('customer_location_id'),
        $source instanceof Proposal => $workingData,
        default => $plan?->only('default_location_id', 'default_location_name') ?? [],
    };
    $summaries = CaseItemRows::summaries($customer, $lines, $defaultMode, $locationDefaults,
        $source instanceof Proposal ? 'Observações comerciais' : 'Observações');
    $counters = CaseItemRows::equipmentCounters($itemCase, $source);
    $count = count($lines);
    $canReorder = $editable && $count > 1 && $editor->canReorderCaseItems();
    $detailsModal = 'case-item-details';
@endphp
<x-filament::section compact class="case-editable" :heading="\App\Filament\Support\CaseItemsSection::TITLE" icon="heroicon-o-queue-list" :description="$count === 1 ? '1 item' : $count.' itens'">
    <x-slot name="afterHeader">
        @if($inSummary)
            <x-filament::button tag="a" :href="ServiceCaseResource::itemsUrl($case, 'servicos')" size="sm" color="gray"
                :icon="$edit['items'] ? 'heroicon-o-pencil-square' : 'heroicon-o-eye'">
                {{ $edit['items'] ? ($lines ? 'Editar serviços' : 'Gerenciar serviços') : 'Ver serviços' }}
            </x-filament::button>
        @elseif(isset($editItemsUrl))
            <x-filament::button tag="a" :href="$editItemsUrl" color="gray" size="sm" icon="heroicon-o-pencil-square"
                aria-label="Editar serviços" data-proposal-destination="itens">Editar</x-filament::button>
        @elseif($editable && $field->isAddable())
            <div wire:loading.attr="inert" wire:target="reorderCaseItem,moveCaseItem">
                {{ $field->getAction($field->getAddActionName()) }}
            </div>
        @endif
    </x-slot>
    <div x-data="{ itemDetails: {} }">
        @if(isset($editItemsUrl) && $errors->hasAny(['data.items', 'data.items.*']))
            <p data-validation-error class="mb-3 text-sm text-danger-600 dark:text-danger-300" role="alert">{{ $errors->first('data.items') ?: $errors->first('data.items.*') }}</p>
        @elseif($editable && !$editor->originalItem && $errors->any())
            <p class="mb-3 text-sm text-danger-600 dark:text-danger-300" role="alert">{{ $errors->first() }}</p>
        @endif
        @if(!$lines)
            <p class="text-sm text-gray-500 dark:text-gray-400">Ainda não há itens identificados.</p>
        @else
            @if($editable)
                <p class="mb-3 text-sm text-gray-600 dark:text-gray-300">
                    @if($canReorder)
                        Arraste o ícone ao lado do número para mudar a ordem. Em <strong>Ações</strong>, você também pode mover ou editar o serviço.
                    @else
                        Para alterar um serviço, abra <strong>Ações</strong> na linha desejada e escolha <strong>Editar</strong>.
                    @endif
                </p>
            @endif
            @if(!$inSummary && collect($summaries)->contains('requiresAsset', true) && $counters)
                <p class="mb-3 text-sm text-gray-600 dark:text-gray-300">Em Equipamentos, 2/5 significa que 2 dos 5 equipamentos previstos já foram vinculados. Registre a entrada física em Equipamentos quando o cliente fizer a entrega.</p>
            @endif
            @if($canReorder)
                <div wire:loading.flex wire:target="reorderCaseItem,moveCaseItem" role="status" class="mb-2 items-center gap-2 text-sm">
                    <x-filament::loading-indicator class="size-4" /> Salvando a ordem dos serviços…
                </div>
            @endif
            <div class="case-items-scroll" tabindex="0" role="region" aria-label="Itens do atendimento"
                @if($editable) wire:loading.attr="inert" wire:target="reorderCaseItem,moveCaseItem" @endif>
                <table class="case-items-table">
                    <thead>
                        <tr>
                            <th scope="col" @class(['ci-sort-number' => $canReorder])>Nº</th>
                            <th scope="col">Equipamento e serviço</th>
                            <th scope="col" class="ci-mode">Modalidade</th>
                            <th scope="col" class="ci-qty">Qtd.</th>
                            <th scope="col" class="ci-links">Equipamentos</th>
                            @if($showPrices)
                                <th scope="col" class="ci-price">{{ $isRequest ? 'Valor negociado' : 'Valor unitário' }}</th>
                                <th scope="col" class="ci-total">Total</th>
                            @endif
                            @if($editable)<th scope="col" class="ci-actions">Ações</th>@endif
                        </tr>
                    </thead>
                    {{-- Sortable reports the destination before "end". Keep the saved order until Livewire renders the result. --}}
                    <tbody wire:key="case-items-{{ $canReorder ? 'sortable' : 'fixed' }}"
                        @if($canReorder)
                            wire:sort="reorderCaseItem"
                            wire:sort:config="{ direction: 'vertical' }"
                            x-data="{ followingRow: null }"
                            x-on:choose.self="followingRow = $event.item.nextSibling"
                            x-on:end.self="if ($event.oldIndex !== $event.newIndex) $el.insertBefore($event.item, followingRow)"
                        @endif>
                        @foreach($lines as $key => $line)
                            @php
                                $number = str_pad($loop->iteration, 2, '0', STR_PAD_LEFT);
                                $quantity = $line['quantity'] ?? null;
                                $summary = $summaries[$key];
                                $counter = $counters[$line['id'] ?? null] ?? null;
                                if ($counter && ! $counter['linked'] && ! $summary['requiresAsset']) {
                                    $counter['label'] = 'Opcional';
                                    $counter['optional'] = true;
                                }
                                if ($showPrices) {
                                    $amounts = $serviceTotals['rows'][$key];
                                }
                            @endphp
                            <tr wire:key="case-row-{{ $canReorder ? $line['id'] : $key }}" @if($canReorder) wire:sort:item="{{ $line['id'] }}" @endif>
                                <td @class(['ci-sort-number' => $canReorder])>
                                    @if($canReorder)
                                        <span wire:sort:handle data-reorder-handle aria-hidden="true" title="Arrastar para mover o item {{ $number }}">
                                            <x-filament::icon icon="heroicon-m-bars-3" />
                                        </span>
                                    @endif
                                    {{ $number }}
                                </td>
                                <td class="ci-label">
                                    <p class="ci-item-name truncate font-medium">{{ $summary['label'] }}</p>
                                    <div class="ci-mobile-mode mt-1 text-xs text-gray-600 dark:text-gray-300" title="Modalidade">{{ $summary['modeLabel'] }}</div>
                                    @if($showPlace && $summary['siteLabel'])
                                        <div data-item-place class="mt-1 text-xs wrap-anywhere text-gray-600 dark:text-gray-300">{{ $summary['siteLabel'] }}</div>
                                    @endif
                                    @if($counter)
                                        <div class="ci-mobile-links">
                                            @include('filament.service-cases.equipment-counter')
                                        </div>
                                    @endif
                                    @include('filament.service-cases.item-details-trigger', [
                                        'detailsNumber' => $number,
                                        'detailsGroups' => $summary['detailGroups'],
                                    ])
                                </td>
                                <td class="ci-mode">{{ $summary['modeLabel'] }}</td>
                                <td class="ci-qty">
                                    {{ str_replace('.', ',', str_contains((string) $quantity, '.') ? rtrim(rtrim($quantity, '0'), '.') : $quantity) }}
                                </td>
                                <td class="ci-links">
                                    @if($counter)
                                        @include('filament.service-cases.equipment-counter')
                                    @else
                                        —
                                    @endif
                                </td>
                                @if($showPrices)
                                    <td class="ci-price">
                                        {{ $amounts['price'] !== null ? ProposalTotals::format($amounts['price']) : '—' }}
                                        @if($amounts['suggested'])
                                            <span class="block text-xs text-gray-500 dark:text-gray-400">Sugerido</span>
                                        @endif
                                    </td>
                                    <td class="ci-total">{{ $amounts['total'] !== null ? ProposalTotals::format($amounts['total']) : '—' }}</td>
                                @endif
                                @if($editable)
                                    <td class="ci-actions">
                                        @include('filament.components.item-actions', [
                                            'moveItemId' => $canReorder ? $line['id'] : null,
                                            'remove' => $field->isDeletable() ? ($editor->removeCaseItemAction)(['key' => $key]) : null,
                                            'detailErrors' => false, 'hasDetails' => false,
                                        ])
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @include('filament.service-cases.item-details-dialog')
            <p class="mt-2 text-xs text-gray-500 sm:hidden dark:text-gray-400">Deslize a tabela para ver {{ $showPrices ? 'quantidades e valores' : 'as quantidades' }}.</p>
            @include('filament.service-cases.items-totals')
        @endif
    </div>
</x-filament::section>
