@php
    use App\Filament\Resources\CustomerResource;
    use App\Models\CustomerLocation;

    $isLocation = $entry instanceof CustomerLocation;
    $fields = $isLocation ? [
        'type_name' => 'Tipo de instalação',
        'code' => 'Código da instalação',
        'external_code' => 'Código no cliente',
        'vessel_type' => 'Tipo de embarcação',
        'imo_number' => 'Número IMO',
        'responsible_name' => 'Responsável no local',
    ] : ['position' => 'Cargo / função'];
@endphp
<div class="case-client-data grid gap-4" data-customer-entry>
    <div class="flex flex-wrap items-center gap-2">
        <h3 class="text-base font-semibold">{{ $entry->name }}</h3>
        <x-filament::badge :color="$entry->active ? 'success' : 'gray'">
            {{ $isLocation ? ($entry->active ? 'Ativa' : 'Inativa') : ($entry->active ? 'Ativo' : 'Inativo') }}
        </x-filament::badge>
        @if(!$isLocation && $entry->is_primary)
            <x-filament::badge>Principal</x-filament::badge>
        @endif
    </div>
    <dl class="grid gap-3 sm:grid-cols-2">
        @foreach($fields as $field => $label)
            @if(filled($entry->$field))
                <div><dt>{{ $label }}</dt><dd>{{ $entry->$field }}</dd></div>
            @endif
        @endforeach
        @if($isLocation && filled($address = CustomerResource::addressSummary($entry->address)))
            <div class="col-span-full"><dt>Endereço</dt><dd>{{ $address }}</dd></div>
        @endif
        @if(!$isLocation || filled($entry->phone) || filled($entry->email))
            @include('filament.service-cases.customer-channels', ['person' => $entry])
        @endif
        @if(filled($entry->notes))
            <div class="col-span-full border-t border-gray-200 pt-3 dark:border-gray-700">
                <dt>Observações</dt>
                <dd class="whitespace-pre-line">{{ $entry->notes }}</dd>
            </div>
        @endif
    </dl>
</div>
