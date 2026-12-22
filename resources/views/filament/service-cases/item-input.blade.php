<x-filament::input.wrapper :disabled="$disabled ?? false" :valid="!$errors->has($path.'.'.$name)">
    <x-filament::input type="text" inputmode="decimal" :disabled="$disabled ?? false" :placeholder="($disabled ?? false) ? 'Defina o serviço' : '—'"
        aria-label="{{ $label }} do item {{ $number }}" wire:model.live.debounce.350ms="{{ $path }}.{{ $name }}" />
</x-filament::input.wrapper>
@error($path.'.'.$name)<span data-validation-error class="text-xs text-danger-600 dark:text-danger-300" role="alert">{{ $message }}</span>@enderror
