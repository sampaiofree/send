@php
    use App\Filament\Support\CaseItemRows;
    use App\Models\CustomerRequest;
    use App\Models\Proposal;
    use App\Services\Proposals\ProposalTotals;

    if ($editable) {
        $field = $editor->form->getComponentByStatePath('items');
        $lines = $editor->itemBaseline['items'] ?? [];
        $defaultMode = $editor->itemBaseline['default_mode'] ?? null;
    }
    $isRequest = $source instanceof CustomerRequest;
    $showPrices = $source instanceof Proposal || ($isRequest && Gate::allows('create', Proposal::class));
    $requestItems = $isRequest ? $source->items->keyBy('id') : null;
    if ($isRequest && $editable) {
        foreach ($lines as $key => $line) {
            $lines[$key]['classification_hint'] = $requestItems->get($line['id'])?->classification_hint;
        }
    }
    $showPlace = !$isRequest && ($editable ? $this->editingCase() : $case)?->work_order_id;
    $locationDefaults = match (true) {
        $editable => $editor->itemBaseline,
        $isRequest => $source->only('customer_location_id'),
        $source instanceof Proposal => $workingData,
        default => $plan?->only('default_location_id', 'default_location_name') ?? [],
    };
    $summaries = CaseItemRows::summaries($customer, $lines, $defaultMode, $locationDefaults,
        $source instanceof Proposal ? 'Observações comerciais' : 'Observações');
    $counters = CaseItemRows::equipmentCounters($editable ? $this->editingCase() : $case, $source);
    $count = count($lines);
    $detailsModal = 'case-item-details';
@endphp
<x-filament::section compact class="case-editable" :heading="\App\Filament\Support\CaseItemsSection::TITLE" icon="heroicon-o-queue-list" :description="$count === 1 ? '1 item' : $count.' itens'">
    <x-slot name="afterHeader">
        @if(isset($editItemsUrl))
            <x-filament::button tag="a" :href="$editItemsUrl" color="gray" size="sm" icon="heroicon-o-pencil-square"
                aria-label="Editar serviços" data-proposal-destination="itens">Editar</x-filament::button>
        @elseif($editable && $field->isAddable())
            {{ $field->getAction($field->getAddActionName()) }}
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
                <p class="mb-3 text-sm text-gray-600 dark:text-gray-300">Para alterar um serviço, abra <strong>Ações</strong> na linha desejada e escolha <strong>Editar</strong>.</p>
            @endif
            @if(collect($summaries)->contains('requiresAsset', true) && $counters)
                <p class="mb-3 text-sm text-gray-600 dark:text-gray-300">Em Equipamentos, 2/5 significa que 2 dos 5 equipamentos previstos já foram vinculados. Registre a entrada física em Equipamentos quando o cliente fizer a entrega.</p>
            @endif
            <div class="case-items-scroll" tabindex="0" role="region" aria-label="Itens do atendimento">
                <table class="case-items-table">
                    <thead>
                        <tr>
                            <th scope="col">Nº</th>
                            <th scope="col">Equipamento e serviço</th>
                            <th scope="col" class="ci-qty">Qtd.</th>
                            <th scope="col" class="ci-links">Equipamentos</th>
                            @if($showPrices)
                                <th scope="col" class="ci-price">{{ $isRequest ? 'Valor negociado' : 'Valor unitário' }}</th>
                                <th scope="col" class="ci-total">Total</th>
                            @endif
                            @if($editable)<th scope="col" class="ci-actions">Ações</th>@endif
                        </tr>
                    </thead>
                    <tbody>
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
                                    $requestItem = $requestItems?->get($line['id']);
                                    $price = $isRequest ? ($requestItem?->negotiated_price ?? $requestItem?->suggested_price) : ($line['unit_price'] ?? null);
                                    $price = filled($price) ? str_replace(',', '.', (string) $price) : null;
                                    $total = ProposalTotals::previewLine(['quantity' => $quantity, 'unit_price' => $price, 'discount' => $line['discount'] ?? null]);
                                }
                            @endphp
                            <tr wire:key="case-row-{{ $key }}">
                                <td>{{ $number }}</td>
                                <td class="ci-label">
                                    <p class="ci-item-name truncate font-medium">{{ $summary['label'] }}</p>
                                    @if($showPlace && $summary['place'])
                                        <div data-item-place class="mt-1 text-xs wrap-anywhere text-gray-600 dark:text-gray-300">{{ $summary['place'] }}</div>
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
                                        {{ $price !== null ? ProposalTotals::format($price) : '—' }}
                                        @if($isRequest && $requestItem?->negotiated_price === null && $price !== null)
                                            <span class="block text-xs text-gray-500 dark:text-gray-400">Sugerido</span>
                                        @endif
                                    </td>
                                    <td class="ci-total">{{ $total ? ProposalTotals::format($total['line_total']) : '—' }}</td>
                                @endif
                                @if($editable)
                                    <td class="ci-actions">
                                        @include('filament.components.item-actions', [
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
        @endif
    </div>
</x-filament::section>
