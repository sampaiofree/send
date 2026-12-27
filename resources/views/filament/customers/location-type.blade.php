<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    @php
        $listId = $getId().'-options';
        $inputAttributes = new \Illuminate\View\ComponentAttributeBag([
            ...$getAccessibilityAttributes(),
            $applyStateBindingModifiers('wire:model') => $getStatePath(),
        ]);
    @endphp
    <div
        class="relative"
        x-data="{
            open: false,
            active: -1,
            options: @js($getDatalistOptions()),
            matches: [],
            normalize(value) {
                return value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
            },
            show(query = '') {
                const term = this.normalize(query.trim())
                this.matches = this.options.filter(option => this.normalize(option).includes(term))
                this.active = -1
                this.open = true
                this.$nextTick(() => this.$refs.list.scrollTop = 0)
            },
            move(step) {
                if (!this.open) this.show()
                const count = this.matches.length
                if (!count) return
                this.active = this.active < 0 ? (step > 0 ? 0 : count - 1) : (this.active + step + count) % count
                this.$nextTick(() => this.$refs.list.querySelector('[aria-selected=true]')?.scrollIntoView({ block: 'nearest' }))
            },
            choose(option) {
                this.$refs.input.value = option
                this.$refs.input.dispatchEvent(new Event('input', { bubbles: true }))
                this.open = false
                this.$refs.input.focus()
            },
        }"
        x-on:click.outside="open = false"
        x-on:keydown.escape="if (open) { $event.stopPropagation(); open = false }"
    >
        <x-filament::input.wrapper :valid="! $hasValidationError()" :disabled="$isDisabled()">
            <div class="flex items-stretch">
                <x-filament::input
                    :attributes="$inputAttributes"
                    :id="$getId()" :placeholder="$getPlaceholder()" :maxlength="$getMaxLength()"
                    :disabled="$isDisabled()" :required="$isRequired()"
                    type="text" autocomplete="off" class="min-w-0 flex-1"
                    role="combobox" aria-autocomplete="list" aria-controls="{{ $listId }}"
                    x-ref="input" x-bind:aria-expanded="open"
                    x-bind:aria-activedescendant="open && active >= 0 ? $refs.list.id + '-' + active : null"
                    x-on:click="show()" x-on:input="show($event.target.value)" x-on:blur="open = false"
                    x-on:keydown.down.prevent="move(1)" x-on:keydown.up.prevent="move(-1)"
                    x-on:keydown.enter="if (open && active >= 0 && !$event.isComposing) { $event.preventDefault(); choose(matches[active]) }"
                />
                <button
                    type="button" tabindex="-1" @disabled($isDisabled())
                    aria-label="Mostrar tipos de instalação" aria-controls="{{ $listId }}" x-bind:aria-expanded="open"
                    class="flex w-11 shrink-0 cursor-pointer items-center justify-center text-gray-500 hover:text-primary-600 dark:text-gray-400 dark:hover:text-primary-300"
                    x-on:mousedown.prevent x-on:click="$refs.input.focus(); if (open) open = false; else show()"
                >
                    <x-filament::icon icon="heroicon-m-chevron-down" class="size-5" x-bind:class="{ 'rotate-180': open }" />
                </button>
            </div>
        </x-filament::input.wrapper>
        <div x-cloak x-show="open" class="absolute inset-x-0 top-full z-50 mt-1 rounded-lg bg-white p-1 text-sm shadow-lg ring-1 ring-gray-950/10 dark:bg-gray-900 dark:ring-white/20">
            <ul id="{{ $listId }}" x-ref="list" role="listbox" aria-label="Tipos de instalação"
                x-on:mousedown.prevent class="max-h-60 overflow-y-auto overscroll-contain">
                <template x-for="(option, index) in matches" :key="option">
                    <li
                        role="option" x-bind:id="$refs.list.id + '-' + index" x-text="option"
                        x-bind:aria-selected="active === index"
                        class="cursor-pointer rounded-md px-3 py-2.5 wrap-anywhere hover:bg-gray-50 aria-selected:bg-primary-50 aria-selected:text-primary-700 dark:hover:bg-white/5 dark:aria-selected:bg-primary-500/20 dark:aria-selected:text-primary-200"
                        x-on:click="choose(option)"
                    ></li>
                </template>
            </ul>
            <p x-show="!matches.length" role="status" class="px-3 py-2 text-gray-600 dark:text-gray-300">
                Nenhuma sugestão. Você pode usar o tipo digitado.
            </p>
        </div>
    </div>
</x-dynamic-component>
