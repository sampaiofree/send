<div class="grid min-w-0 gap-5" data-order-editor>
    @if($errors->hasAny(['data.items', 'data.items.*']))
        @include('filament.service-cases.item-errors', ['url' => $this->caseItemsUrl()])
    @endif
    @foreach(['customer_id', 'direct_reason'] as $field)
        @error("data.$field")
            <p role="alert" data-validation-error class="text-sm text-danger-600 dark:text-danger-300">{{ $message }}</p>
        @enderror
    @endforeach
    @error('data.customer_contact_id')
        <p role="alert" data-validation-error class="text-sm text-danger-600 dark:text-danger-300">Confira o solicitante em Atendimento → Resumo antes de salvar.</p>
    @enderror
    @if($errors->hasAny(['data.default_mode', 'data.default_location_kind', 'data.default_location_id', 'data.default_location_name']))
        <p role="alert" data-validation-error class="text-sm text-danger-600 dark:text-danger-300">Confira a modalidade e o local previstos em Equipamentos e serviços antes de salvar.</p>
    @endif
    {{ $this->content }}
    <x-filament-actions::modals />
    @include('filament.components.discard-changes', ['caseAdvance' => true])
</div>
