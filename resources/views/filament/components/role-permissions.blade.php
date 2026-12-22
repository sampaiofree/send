@php
    $options = $getOptions();
    $enabled = $isDisabled() ? [] : $getEnabledOptions();
    $groups = \App\Filament\Support\PermissionGroups::forOptions($options);
    $index = [];
    foreach ($groups as $category => $group) {
        foreach ($group['keys'] as $key) {
            $index[$key] = $category.' '.$options[$key].' '.$getDescription($key);
        }
    }
    $statePath = $getStatePath();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field" label-tag="div">
    <div class="send-permissions fi-fo-checkbox-list space-y-3"
        x-data="{
            index: @js($index),
            enabled: @js(array_keys($enabled)),
            visible: @js(array_keys($options)),
            expanded: {},
            searchExpanded: {},
            searching: false,
            get selected() { return this.$wire.$get(@js($statePath)) ?? [] },
            normalize(text) {
                return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim()
            },
            filter(text) {
                const term = this.normalize(text)
                this.searching = !!term
                this.searchExpanded = {}
                this.visible = Object.keys(this.index).filter(key => this.normalize(this.index[key]).includes(term))
            }
        }">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <span class="text-base font-semibold text-gray-950 dark:text-white" aria-hidden="true">{{ $getLabel() }}</span>
            <span class="text-xs text-gray-600 tabular-nums sm:text-sm dark:text-gray-300" role="status">
                <span x-text="selected.length">{{ count($getState() ?? []) }}</span> de {{ count($options) }} selecionadas
            </span>
        </div>
        <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass" inline-prefix>
            <x-filament::input inline-prefix type="search" autocomplete="off" :placeholder="$getSearchPrompt()"
                :aria-label="$getSearchPrompt()" x-on:input="filter($event.target.value)" x-on:keydown.enter.prevent />
        </x-filament::input.wrapper>

        <div class="grid gap-px overflow-hidden rounded-xl border border-gray-200 bg-gray-200 dark:border-white/10 dark:bg-gray-700" role="group" aria-label="{{ $getLabel() }}" x-show="visible.length">
            @foreach ($groups as $category => $group)
                @php $id = $getId().'-group-'.$loop->index; @endphp
                <div wire:key="{{ $id }}" class="min-w-0 bg-white dark:bg-gray-900"
                    x-data="{
                        keys: @js($group['keys']),
                        get count() { return this.keys.filter(key => this.selected.includes(key)).length },
                        get selectable() { return this.keys.filter(key => this.enabled.includes(key) && this.visible.includes(key)) },
                        get allSelected() { return this.selectable.every(key => this.selected.includes(key)) },
                        get selectionLabel() {
                            if (this.searching) return this.allSelected ? 'Desmarcar visíveis' : 'Selecionar visíveis'
                            return this.allSelected ? 'Desmarcar todas' : 'Selecionar todas'
                        },
                        toggleSelection() {
                            const keys = this.selectable
                            const next = this.allSelected
                                ? this.selected.filter(key => !keys.includes(key))
                                : [...new Set([...this.selected, ...keys])]
                            this.$wire.$set(@js($statePath), next, false)
                        },
                        get open() { return this.searching ? this.searchExpanded[this.keys[0]] ?? true : this.expanded[this.keys[0]] ?? false },
                        toggle() { (this.searching ? this.searchExpanded : this.expanded)[this.keys[0]] = !this.open }
                    }"
                    x-show="keys.some(key => visible.includes(key))">
                    <button type="button" x-on:click="toggle()" x-bind:aria-expanded="open" aria-controls="{{ $id }}"
                        class="send-permission-heading group">
                        <x-filament::icon :icon="$group['icon']" class="size-5 shrink-0 text-gray-500 group-aria-expanded:text-primary-600 dark:text-gray-400 dark:group-aria-expanded:text-primary-300" />
                        <span class="flex-1">{{ $category }}</span>
                        <span class="send-permission-count" x-bind:class="{ 'has-selection': count > 0 }">
                            <span x-text="count"></span> de {{ count($group['keys']) }}
                        </span>
                        <x-filament::icon icon="heroicon-m-chevron-down" class="size-4 shrink-0 text-gray-500 group-aria-expanded:rotate-180 dark:text-gray-400" />
                    </button>
                    <div id="{{ $id }}" x-show="open" x-cloak>
                        <div class="border-t border-gray-100 px-3 sm:ps-12 dark:border-white/10" x-show="selectable.length">
                            <x-filament::link tag="button" type="button" class="py-3" x-on:click="toggleSelection()">
                                <span x-text="selectionLabel"></span>
                                <span class="sr-only"> em {{ $category }}</span>
                            </x-filament::link>
                        </div>
                        @foreach ($group['keys'] as $key)
                            <label class="fi-fo-checkbox-list-option" wire:key="{{ $id }}.{{ $key }}"
                                x-show="visible.includes(@js($key))">
                                <input type="checkbox" class="fi-checkbox-input fi-valid"
                                    {{ $applyStateBindingModifiers('wire:model') }}="{{ $statePath }}" value="{{ $key }}"
                                    @disabled(! isset($enabled[$key])) />
                                <span class="fi-fo-checkbox-list-option-text">
                                    <span class="fi-fo-checkbox-list-option-label">{{ $options[$key] }}</span>
                                    <span class="fi-fo-checkbox-list-option-description">{{ $getDescription($key) }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
        <p x-show="! visible.length" x-cloak role="status" class="text-sm text-gray-600 dark:text-gray-300">{{ $getNoSearchResultsMessage() }}</p>
    </div>
</x-dynamic-component>
