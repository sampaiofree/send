@php
    use App\Filament\Support\CaseItemRows;
    use App\Models\CustomerRequest;
    use App\Models\Proposal;
    use App\Services\Proposals\ProposalTotals;

    if ($editable) {
        $field = $editor->form->getComponentByStatePath('items');
        $items = $field->getItems();
        $lines = $editor->data['items'] ?? [];
        $defaultMode = $editor->data['default_mode'] ?? null;
        $editingKey = $editor->originalItem['key'] ?? null;
        if (($editor->originalItem['new'] ?? false) && ($source instanceof CustomerRequest || $source instanceof Proposal)) {
            unset($lines[$editingKey]);
        }
    }
    $isRequest = $source instanceof CustomerRequest;
    $priceKey = $source instanceof Proposal ? 'unit_price' : ($isRequest && Gate::allows('create', Proposal::class) ? 'negotiated_price' : null);
    if ($isRequest && $editable) {
        $requestItems = $source->items->keyBy('id');
        foreach ($lines as $key => $line) {
            $item = $requestItems->get($line['id'] ?? null);
            if ($item && $item->service_id === (int) ($line['service_id'] ?? 0)) {
                $lines[$key]['classification_hint'] = $item->classification_hint;
            }
        }
    }
    $showPlace = !$isRequest && ($editable ? $this->editingCase() : $case)?->work_order_id;
    $locationDefaults = match (true) {
        $editable => $editor->data,
        $isRequest => $source->only('customer_location_id'),
        $source instanceof Proposal => $workingData,
        default => $plan?->only('default_location_id', 'default_location_name') ?? [],
    };
    $summaries = CaseItemRows::summaries($customer, $lines, $defaultMode, $locationDefaults,
        $source instanceof Proposal ? 'Observações comerciais' : 'Observações');
    $saved = !$editable && $isRequest && $priceKey ? $source->items->keyBy('id') : null;
    $count = count($lines);
    $detailsModal = 'case-item-details';
@endphp
<x-filament::section compact class="case-editable" heading="Equipamentos e serviços" icon="heroicon-o-queue-list" :description="$count === 1 ? '1 item' : $count.' itens'">
    <x-slot name="afterHeader">
        @if(isset($editItemsUrl))
            <x-filament::button tag="a" :href="$editItemsUrl" color="gray" size="sm" icon="heroicon-o-pencil-square"
                aria-label="Editar equipamentos e serviços" data-proposal-destination="itens">Editar</x-filament::button>
        @elseif($editable && $field->isAddable())
            {{ $field->getAction($field->getAddActionName()) }}
        @endif
    </x-slot>
    <div x-data="{ itemDetails: {} }">
        @if($editable && !empty($editor->returnToProposal))
            <p class="mb-3 text-sm text-gray-600 dark:text-gray-300">Ao salvar na linha, você volta à proposta. Se houver outras linhas alteradas, salve cada uma antes de voltar.</p>
        @endif
        @if(isset($editItemsUrl) && $errors->hasAny(['data.items', 'data.items.*']))
            <p data-validation-error class="mb-3 text-sm text-danger-600 dark:text-danger-300" role="alert">{{ $errors->first('data.items') ?: $errors->first('data.items.*') }}</p>
        @elseif($editable && $editingKey === null && $errors->any())
            <p class="mb-3 text-sm text-danger-600 dark:text-danger-300" role="alert">{{ $errors->first() }}</p>
        @endif
        @if(!$lines)
            <p class="text-sm text-gray-500 dark:text-gray-400">Ainda não há itens identificados.</p>
        @else
            <div class="case-items-scroll" tabindex="0" role="region" aria-label="Itens do atendimento">
                <table class="case-items-table">
                    <thead>
                        <tr>
                            <th scope="col">Nº</th>
                            <th scope="col">Equipamento e serviço</th>
                            <th scope="col" class="ci-qty">Qtd.</th>
                            @if($priceKey)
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
                                $quantity = ($line['kind'] ?? null) === 'asset' && isset($line['asset_ids']) ? count($line['asset_ids']) : ($line['quantity'] ?? null);
                                $summary = $summaries[$key];
                                $price = $priceKey ? ($line[$priceKey] ?? null) : null;
                                $jsKey = \Illuminate\Support\Js::from((string) $key);
                                $path = "data.items.$key";
                                if ($saved) {
                                    $requestItem = $saved->get($line['id']);
                                    $price = $requestItem?->negotiated_price ?? $requestItem?->suggested_price;
                                }
                                $total = $priceKey && !($isRequest && $editable) ? ProposalTotals::previewLine(['quantity' => $quantity, 'unit_price' => $price, 'discount' => $line['discount'] ?? null]) : null;
                                if ($editable) {
                                    $schema = $items[$key];
                                    $qtyField = $schema->getComponentByStatePath('quantity');
                                    $priceField = $priceKey ? $schema->getComponentByStatePath($priceKey) : null;
                                }
                            @endphp
                            <tr wire:key="case-row-{{ $key }}">
                                <td>{{ $number }}</td>
                                <td class="ci-label">
                                    <p class="ci-item-name truncate font-medium">{{ $summary['label'] }}</p>
                                    @if($showPlace && $summary['place'])
                                        <div data-item-place class="mt-1 text-xs wrap-anywhere text-gray-600 dark:text-gray-300">{{ $summary['place'] }}</div>
                                    @endif
                                    @include('filament.service-cases.item-details-trigger', [
                                        'detailsNumber' => $number,
                                        'detailsGroups' => $summary['detailGroups'],
                                    ])
                                </td>
                                <td class="ci-qty">
                                    @if($editable && $qtyField && !$qtyField->isDisabled() && ($line['kind'] ?? null) !== 'asset')
                                        @include('filament.service-cases.item-input', ['name' => 'quantity', 'label' => 'Quantidade'])
                                    @else
                                        {{ str_replace('.', ',', str_contains((string) $quantity, '.') ? rtrim(rtrim($quantity, '0'), '.') : $quantity) }}
                                    @endif
                                </td>
                                @if($priceKey)
                                    <td class="ci-price">
                                        @if($editable)
                                            @include('filament.service-cases.item-input', ['name' => $priceKey, 'label' => $priceField->getLabel(), 'disabled' => $priceField->isDisabled()])
                                        @else
                                            {{ filled($price) ? ProposalTotals::format($price) : '—' }}
                                            @if($saved && $requestItem?->negotiated_price === null && filled($price))
                                                <span class="block text-xs text-gray-500 dark:text-gray-400">Sugerido</span>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="ci-total">
                                        @if($isRequest && $editable)
                                            {{ $schema->getComponentByStatePath('line_total')->getState() }}
                                        @else
                                            {{ $total ? ProposalTotals::format($total['line_total']) : '—' }}
                                        @endif
                                    </td>
                                @endif
                                @if($editable)
                                    <td class="ci-actions">
                                        <div x-data="{ get changed() {
                                            const row = $wire.data.items[{{ $jsKey }}]
                                            const base = $wire.itemBaseline.items[{{ $jsKey }}]
                                            return !!row && !!base && @js(array_values(array_filter(['quantity', $priceKey]))).some(name => (row[name] ?? '') !== (base[name] ?? ''))
                                        } }">
                                            <x-filament::button size="sm" color="gray" icon="heroicon-o-pencil-square" x-bind:class="{ 'ci-compact': changed }" aria-label="Editar item {{ $number }}"
                                                wire:click="openItemDetails({{ $jsKey }})" wire:loading.attr="disabled"><span x-show="!changed">Editar</span></x-filament::button>
                                            <x-filament::button x-show="changed" x-cloak size="sm" color="primary" aria-label="Salvar item {{ $number }}{{ !empty($editor->returnToProposal) ? ' e voltar à proposta' : '' }}"
                                                wire:click="saveCaseItem({{ $jsKey }}{{ !empty($editor->returnToProposal) ? ', true' : '' }})" wire:loading.attr="disabled">Salvar</x-filament::button>
                                            @if($field->isDeletable())
                                                <div x-show="!changed">
                                                    @php($remove = ($editor->removeCaseItemAction)(['key' => $key]))
                                                    <x-filament-actions::group :actions="[$remove]" label="Opções do item {{ $number }}" icon="heroicon-m-ellipsis-vertical" color="gray" icon-button />
                                                </div>
                                            @endif
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @include('filament.service-cases.item-details-dialog')
            <p class="mt-2 text-xs text-gray-500 sm:hidden dark:text-gray-400">Deslize a tabela para ver {{ $priceKey ? 'quantidades e valores' : 'as quantidades' }}.</p>
        @endif
    </div>
</x-filament::section>
