<div role="alert" class="text-sm text-danger-600 dark:text-danger-300" data-validation-error>
    {{ $errors->first('data.items') ?: $errors->first('data.items.*') }}
    Confira os dados na aba <x-filament::link :href="$url">Equipamentos e serviços</x-filament::link> antes de salvar.
</div>
