@php
    use App\Filament\Support\CaseItemRows;
    use App\Models\CustomerRequest;
    use App\Models\Proposal;
    use App\Services\Proposals\ProposalTotals;
    use Illuminate\Support\Arr;

    $saveWithProposal = $saveWithProposal ?? false;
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
    $isRequest = !$saveWithProposal && $source instanceof CustomerRequest;
    $priceKey = $saveWithProposal || $source instanceof Proposal ? 'unit_price' : ($isRequest && Gate::allows('create', Proposal::class) ? 'negotiated_price' : null);
    if ($isRequest && $editable) {
        $requestItems = $source->items->keyBy('id');
        foreach ($lines as $key => $line) {
            $item = $requestItems->get($line['id'] ?? null);
            if ($item && $item->service_id === (int) ($line['service_id'] ?? 0)) {
                $lines[$key]['classification_hint'] = $item->classification_hint;
            }
        }
    }
    $summaries = CaseItemRows::summaries($customer, $lines, $defaultMode);
    $saved = !$editable && $isRequest && $priceKey ? $source->items->keyBy('id') : null;
    $count = count($lines);
@endphp
<x-filament::section compact class="case-editable" heading="Equipamentos e serviços" icon="heroicon-o-queue-list" :description="$count === 1 ? '1 item' : $count.' itens'">
    <x-slot name="afterHeader">
        @if($editable && $field->isAddable())
            {{ $field->getAction($field->getAddActionName()) }}
        @endif
    </x-slot>
    @if($saveWithProposal)
        <p class="mb-3 text-sm text-gray-600 dark:text-gray-300">As alterações nos itens são gravadas ao salvar a proposta.</p>
        @error('data.items')
            <p data-validation-error class="mb-3 text-sm text-danger-600 dark:text-danger-300" role="alert">{{ $message }}</p>
        @enderror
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
                            $detailErrors = $saveWithProposal ? Arr::except($errors->get("$path.*"), ["$path.quantity", "$path.unit_price"]) : [];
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
                                <x-filament::dropdown :menu="false" placement="bottom-start" width="sm" max-height="50vh">
                                    <x-slot name="trigger">
                                        <button type="button" aria-label="Resumo do item {{ $number }} · {{ $summary['label'] }}">
                                            <span>{{ $summary['label'] }}</span>
                                            <x-filament::icon icon="heroicon-m-chevron-down" class="size-4 shrink-0" />
                                        </button>
                                    </x-slot>
                                    <p class="p-3 text-sm wrap-anywhere">{{ $summary['details'] }}</p>
                                </x-filament::dropdown>
                                @if($detailErrors)
                                    <p data-validation-error class="text-xs text-danger-600 dark:text-danger-300" role="alert">{{ Arr::first(Arr::flatten($detailErrors)) }}</p>
                                @endif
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
                                        if (@js($saveWithProposal)) return false
                                        const row = $wire.data.items[{{ $jsKey }}]
                                        const base = $wire.itemBaseline.items[{{ $jsKey }}]
                                        return !!row && !!base && @js(array_values(array_filter(['quantity', $priceKey]))).some(name => (row[name] ?? '') !== (base[name] ?? ''))
                                    } }">
                                        <x-filament::button size="sm" color="gray" icon="heroicon-o-pencil-square" x-bind:class="{ 'ci-compact': changed }" aria-label="Editar item {{ $number }}"
                                            wire:click="openItemDetails({{ $jsKey }})" wire:loading.attr="disabled"><span x-show="!changed">Editar</span></x-filament::button>
                                        @if(!$saveWithProposal)
                                            <x-filament::button x-show="changed" x-cloak size="sm" color="primary" aria-label="Salvar item {{ $number }}"
                                                wire:click="saveCaseItem({{ $jsKey }})" wire:loading.attr="disabled">Salvar</x-filament::button>
                                        @endif
                                        @if($field->isDeletable())
                                            <div x-show="!changed">
                                                @php
                                                    $remove = $saveWithProposal
                                                        ? ($field->getAction($field->getDeleteActionName()))(['item' => $key])
                                                        : ($editor->removeCaseItemAction)(['key' => $key]);
                                                @endphp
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
        <p class="mt-2 text-xs text-gray-500 sm:hidden dark:text-gray-400">Deslize a tabela para ver {{ $priceKey ? 'quantidades e valores' : 'as quantidades' }}.</p>
    @endif
</x-filament::section>
