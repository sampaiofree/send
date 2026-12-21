@php
    use Filament\Forms\Components\Hidden;
    use Filament\Schemas\Components\Group;
    use Illuminate\Support\Arr;

    $items = $getItems();
    $delete = $getAction($getDeleteActionName());
@endphp
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div {{ $getExtraAttributeBag()->class(['send-items']) }} x-data
        x-on:item-added.window="$nextTick(() => {
            const row = Array.from($el.querySelectorAll('[data-item-path]')).find(row => row.dataset.itemPath === $event.detail.path)
            row?.querySelector('.send-cell :is(textarea, input:not([type=hidden]), button[aria-haspopup=listbox]):not([disabled])')?.focus()
        })"
        x-on:form-validation-error.window="$nextTick(() => {
            if ($event.detail.livewireId !== $wire.$id || $wire.originalItem) return
            const error = $wire.$el.querySelector('[data-validation-error]')
            error?.closest('.send-item-actions')?.querySelector('.send-details')?.click()
        })">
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
                    @foreach ($columns as $name => $label)
                        <span role="columnheader">{{ $label }}@if(in_array($name, $requiredColumns, true)) <span aria-hidden="true">*</span>@endif</span>
                    @endforeach
                    <span role="columnheader">Ações</span>
                </div>
                @foreach ($items as $key => $item)
                    @php
                        $path = $item->getStatePath();
                        $number = str_pad($loop->iteration, 2, '0', STR_PAD_LEFT);
                        $hasDetails = collect(Arr::flatten(Arr::only($item->getRawState(), $detailKeys)))->contains(fn ($value) => filled($value));
                        $rowErrors = $errors->get("$path.*");
                        $detailErrors = Arr::except($rowErrors, array_map(fn ($column) => "$path.$column", array_keys($columns)));
                        $remove = $delete(['item' => $key]);
                    @endphp
                    <div role="row" wire:key="{{ $item->getLivewireKey() }}.item" data-item-path="{{ $path }}"
                        @class(['send-item', 'has-errors' => $rowErrors])>
                        <span role="rowheader" class="send-item-number"><span>Item </span>{{ $number }}</span>
                        @foreach ($item->getComponents() as $cell)
                            @if ($cell instanceof Hidden)
                                {{ $cell }}
                            @elseif ($cell instanceof Group)
                                @php($details = $cell)
                            @else
                                <div role="cell" class="send-cell" data-column="{{ $cell->getName() }}">
                                    {!! $cell->toSchemaHtml() !!}
                                </div>
                            @endif
                        @endforeach
                        <div role="cell" class="send-item-actions">
                            <x-filament::button wire:click="openItemDetails({{ \Illuminate\Support\Js::from((string) $key) }})" wire:loading.attr="disabled"
                                :color="$detailErrors ? 'danger' : 'primary'" outlined
                                :icon="$detailErrors ? 'heroicon-o-exclamation-circle' : 'heroicon-o-adjustments-horizontal'"
                                :class="$hasDetails ? 'send-details has-values' : 'send-details'"
                                aria-label="Detalhes do item {{ $number }}{{ $detailErrors ? ' com erros' : ($hasDetails ? ' preenchidos' : '') }}">
                                <span>Detalhes</span>
                            </x-filament::button>
                            @if ($isDeletable() && $remove->isVisible())
                                {{ $remove }}
                            @endif
                            <x-filament::modal id="details-{{ $key }}" slide-over width="2xl" sticky-header sticky-footer
                                :close-by-clicking-away="false" heading="Detalhes do item {{ $number }}"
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
                                {!! $details->toSchemaHtml() !!}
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
