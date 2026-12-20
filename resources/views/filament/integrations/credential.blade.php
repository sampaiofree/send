<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <x-filament::input.wrapper :valid="! $errors->has($getStatePath())">
        <x-filament::input
            :id="$getId()" type="password" autocomplete="new-password" spellcheck="false"
            data-credential wire:ignore
            x-on:input="credentialChanged = $el.value.length > 0"
        />
    </x-filament::input.wrapper>
</x-dynamic-component>
