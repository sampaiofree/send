@php
    use Filament\Forms\Components\Hidden;
    use Filament\Schemas\Components\Group;
    use Illuminate\Support\Arr;

    $items = $getItems();
    $defaultMode = $field->getLivewire()->data['default_mode'] ?? null;
    $editingKey = $field->getLivewire()->originalItem['key'] ?? null;
    $delete = $getAction($getDeleteActionName());
@endphp
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div {{ $getExtraAttributeBag()->class(['send-items']) }} x-data
        x-on:form-validation-error.window="$nextTick(() => {
            if ($event.detail.livewireId !== $wire.$id || $wire.originalItem) return
            const error = $wire.$el.querySelector('[data-validation-error]')
            const item = error?.closest('.send-item-actions')
            if (item?.dataset.itemKey && !item.querySelector('.send-details')?.disabled) {
                $wire.openItemDetails(item.dataset.itemKey)
            }
        })"
    >
        <div class="send-items-header">
            <x-filament::icon icon="heroicon-o-inbox" />
            <div>
                <h2>{{ $getLabel() }}</h2>
                <p>{{ $description }}</p>
            </div>
            @if ($isAddable())
                {{ $getAction($getAddActionName()) }}
            @endif
        </div>
        @if ($items)
            <div role="table" aria-label="{{ $getLabel() }}" class="send-items-table" style="--column-count: {{ count($columns) }}">
                <div role="row" class="send-items-head">
                    <span role="columnheader">Nº</span>
                    <span role="columnheader">Equipamento e serviço</span>
                    <span role="columnheader">Modalidade</span>
                    @foreach ($columns as $name => $label)
                        <span role="columnheader" data-column="{{ $name }}">{{ $label }}@if(in_array($name, $requiredColumns, true)) <span aria-hidden="true">*</span>@endif</span>
                    @endforeach
                    <span role="columnheader">Ações</span>
                </div>
                @foreach ($items as $key => $item)
                    @php
                        $path = $item->getStatePath();
                        $number = str_pad($loop->iteration, 2, '0', STR_PAD_LEFT);
                        $rowErrors = $errors->get("$path.*");
                        $row = $item->getRawState();
                        $service = $services->get($row['service_id'] ?? null);
                        $fixed = \App\Services\PlannedMode::fixed($service?->execution_modes);
                        $override = $row[$modeKey] ?? null;
                        $mode = \App\Services\PlannedMode::resolve($service?->execution_modes, $defaultMode, $override);
                        $editing = $editingKey === (string) $key;
                        $controls = [];
                        $hidden = [];
                        foreach ($item->getComponents() as $part) {
                            if ($part instanceof Hidden) {
                                $hidden[] = $part;
                            } elseif ($part instanceof Group) {
                                $details = $part;
                            } else {
                                $controls[$part->getName()] = $part;
                            }
                        }
                        $lineFields = Arr::only($controls, $editors);
                        $modeField = $controls[$modeKey];
                        $hasDetails = collect(Arr::flatten(Arr::only($row, $detailKeys)))->contains(fn ($value) => filled($value));
                        $detailErrors = Arr::except($rowErrors, array_map(fn ($column) => "$path.$column", [...array_keys($controls), 'planned_mode']));
                        $quickFields = [];
                        $remove = $delete(['item' => $key]);
                    @endphp
                    <div role="row" wire:key="{{ $item->getLivewireKey() }}.item" data-item-path="{{ $path }}"
                        @class(['send-item', 'has-errors' => $rowErrors])>
                        <span role="rowheader" class="send-item-number"><span>Item </span>{{ $number }}</span>
                        @foreach ($hidden as $input)
                            {{ $input }}
                        @endforeach
                        <div role="cell" class="send-item-fields" data-kind="{{ $itemKind }}">
                            @if ($editing)
                                <strong>{{ $service?->name ?: 'Item em edição' }}</strong>
                            @else
                                @foreach ($editors as $name)
                                    @continue($name === 'kind')
                                    @isset($lineFields[$name])
                                        <div data-column="{{ $name }}" wire:key="{{ $item->getLivewireKey() }}.inline.{{ $name }}"
                                            @class(['col-span-full' => $itemKind === 'request' && $name === 'service_id'])>
                                            {!! $lineFields[$name]->toSchemaHtml() !!}
                                        </div>
                                    @endisset
                                @endforeach
                            @endif
                        </div>
                        <div role="cell" class="send-mode">
                            @if ($editing)
                                {{ \App\Services\PlannedMode::OPTIONS[$mode] ?? 'A definir' }}
                            @else
                                {!! $modeField->toSchemaHtml() !!}
                            @endif
                            <small>{{ $fixed ? 'Fixa do serviço' : ($override ? 'Manual' : (isset($mode) ? \App\Services\PlannedMode::OPTIONS[$mode].' · Padrão' : 'A definir')) }}</small>
                            @if ($modeKey !== 'planned_mode' && $errors->has("$path.planned_mode"))
                                <p class="send-details-error" data-validation-error role="alert">{{ $errors->first("$path.planned_mode") }}</p>
                            @endif
                        </div>
                        @foreach ($columns as $name => $label)
                            <div role="cell" class="send-cell" data-column="{{ $name }}">
                                @isset($controls[$name])
                                    @if ($controls[$name] instanceof \Filament\Forms\Components\TextInput)
                                        @php($quickFields[] = $controls[$name])
                                    @endif
                                    {!! $controls[$name]->toSchemaHtml() !!}
                                @else
                                    {{ count($row['asset_ids'] ?? []) ?: '—' }}
                                @endisset
                            </div>
                        @endforeach
                        <div role="cell" class="send-item-actions" data-item-key="{{ $key }}">
                            @if ($isDeletable() && $remove->isVisible())
                                @include('filament.components.item-actions', ['counter' => null])
                            @else
                                <x-filament::button :disabled="$field->isDisabled()" wire:click="openItemDetails({{ \Illuminate\Support\Js::from((string) $key) }})" wire:loading.attr="disabled"
                                    :color="$detailErrors ? 'danger' : 'primary'" outlined
                                    :icon="$detailErrors ? 'heroicon-o-exclamation-circle' : 'heroicon-o-adjustments-horizontal'"
                                    :class="$hasDetails ? 'send-details has-values' : 'send-details'"
                                    title="Editar item {{ $number }}" data-edit-item
                                    aria-label="Editar item {{ $number }}{{ $detailErrors ? ' com erros' : ($hasDetails ? ' preenchidos' : '') }}">
                                    <span>Editar</span>
                                </x-filament::button>
                            @endif
                            <x-filament::modal id="details-{{ $key }}" slide-over width="2xl" sticky-header sticky-footer
                                :close-by-clicking-away="false" heading="Editar item {{ $number }}"
                                x-effect="if (isTrapActive) $nextTick(() => {
                                    $el.querySelector('[data-validation-error]')?.closest('[data-field-wrapper]')
                                        ?.querySelector('input:not([type=hidden],[disabled]), textarea, button[aria-haspopup=listbox]')?.focus()
                                })"
                                :extra-modal-window-attribute-bag="new \Filament\Support\View\ComponentAttributeBag([
                                    'x-on:close-modal.stop' => '$wire.cancelItemDetails()',
                                    'x-on:keydown.enter' => 'if ($event.target.matches(\'input:not([role=combobox])\')) $event.preventDefault()',
                                ])">
                                @if ($detailErrors)
                                    <p class="send-details-error" role="alert">{{ Arr::first(Arr::flatten($detailErrors)) }}</p>
                                @endif
                                @if ($editing)
                                    <div class="grid gap-4 sm:grid-cols-2">
                                        @foreach ($lineFields as $control)
                                            {!! $control->toSchemaHtml() !!}
                                        @endforeach
                                        {!! $modeField->toSchemaHtml() !!}
                                    </div>
                                @endif
                                @if (count($items) <= 3 || $editing || $detailErrors)
                                    {!! $details->toSchemaHtml() !!}
                                @endif
                                @if ($quickFields)
                                    <div class="grid gap-4 sm:grid-cols-2">
                                        @foreach ($quickFields as $quick)
                                            <label class="text-sm font-medium">
                                                {{ $quick->getLabel() }}
                                                <x-filament::input.wrapper :disabled="$quick->isDisabled()">
                                                    <x-filament::input type="text" inputmode="decimal" :disabled="$quick->isDisabled()"
                                                        wire:model.blur="{{ $quick->getStatePath() }}" />
                                                </x-filament::input.wrapper>
                                            </label>
                                        @endforeach
                                    </div>
                                @endif
                                <x-slot name="footer">
                                    <div class="send-details-footer">
                                        <x-filament::button color="gray" x-on:click="$dispatch('close-modal')">Cancelar</x-filament::button>
                                        <x-filament::button wire:click="applyItemDetails" wire:loading.attr="disabled">Aplicar</x-filament::button>
                                    </div>
                                </x-slot>
                            </x-filament::modal>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
        <p class="send-items-count" aria-live="polite">{{ count($items) }} {{ count($items) === 1 ? 'item' : 'itens' }}</p>
    </div>
</x-dynamic-component>
