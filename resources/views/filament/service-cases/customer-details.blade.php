@php
    use App\Enums\CustomerPersonType;
    use App\Filament\Resources\CustomerResource;
    use App\Services\Customers\TaxIdentifier;

    $individual = $customer->person_type === CustomerPersonType::Individual;
@endphp
<div class="case-client-data grid gap-4" data-customer-details>
    <x-filament::section compact heading="Dados cadastrais" icon="heroicon-o-user-circle">
        <x-slot name="afterHeader">{{ $this->editCustomerAction }}</x-slot>
        <dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="col-span-full flex flex-wrap items-center gap-2">
                <dt class="sr-only">{{ $individual ? 'Nome completo' : 'Razão social' }}</dt>
                <dd class="flex flex-wrap items-center gap-2 text-base">
                    {{ $customer->legal_name }}
                    <x-filament::badge :color="$customer->active ? 'success' : 'gray'">{{ $customer->active ? 'Ativo' : 'Inativo' }}</x-filament::badge>
                </dd>
            </div>
            @include('filament.service-cases.customer-channels', ['person' => $customer])
            @if(filled($customer->trade_name))
                <div><dt>Nome fantasia</dt><dd>{{ $customer->trade_name }}</dd></div>
            @endif
            <div><dt>{{ $individual ? 'CPF' : 'CNPJ' }}</dt><dd>{{ TaxIdentifier::format($customer->tax_id) ?: 'Não informado' }}</dd></div>
            <div><dt>Tipo de pessoa</dt><dd>{{ $customer->person_type->getLabel() }}</dd></div>
            <div><dt>Código do cliente</dt><dd>{{ $customer->internal_code }}</dd></div>
            <div class="sm:col-span-2">
                <dt>Endereço principal</dt>
                <dd>{{ CustomerResource::addressSummary($customer->primaryLocation?->address) ?: 'Não informado' }}</dd>
            </div>
            @if(filled($customer->notes))
                <div class="sm:col-span-2"><dt>Observações</dt><dd class="whitespace-pre-line">{{ $customer->notes }}</dd></div>
            @endif
        </dl>
    </x-filament::section>
    <x-filament::section compact collapsible heading="Pessoas de contato" icon="heroicon-o-users">
        <x-slot name="afterHeader">{{ $this->manageContactAction }}</x-slot>
        <div class="divide-y divide-gray-200 dark:divide-white/10">
            @forelse($contacts as $contact)
                <div class="space-y-3 py-4 first:pt-0 last:pb-0" wire:key="case-contact-{{ $contact->id }}">
                    <div class="flex flex-wrap items-center gap-2">
                        <strong class="font-semibold">{{ $contact->name }}</strong>
                        @if($contact->id === $contactId)<x-filament::badge color="info">Solicitante deste atendimento</x-filament::badge>@endif
                        @if(!$contact->active)<x-filament::badge color="gray">Inativo</x-filament::badge>
                        @elseif($contact->is_primary)<x-filament::badge>Principal</x-filament::badge>@endif
                        @if(filled($contact->position))<span class="text-gray-600 dark:text-gray-400">{{ $contact->position }}</span>@endif
                        <div class="sm:ms-auto">{{ ($this->manageContactAction)(['id' => $contact->id]) }}</div>
                    </div>
                    <dl class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        @include('filament.service-cases.customer-channels', ['person' => $contact])
                        @if(filled($contact->notes))
                            <div class="sm:col-span-2"><dt>Observações</dt><dd class="whitespace-pre-line">{{ $contact->notes }}</dd></div>
                        @endif
                    </dl>
                </div>
            @empty
                <p>Nenhum contato cadastrado.</p>
            @endforelse
        </div>
    </x-filament::section>
    <x-filament::section compact collapsible heading="Unidades e instalações" icon="heroicon-o-building-office-2">
        <x-slot name="afterHeader">{{ $this->manageLocationAction }}</x-slot>
        <div class="divide-y divide-gray-200 dark:divide-white/10">
            @forelse($locations as $location)
                <div class="space-y-3 py-4 first:pt-0 last:pb-0" wire:key="case-location-{{ $location->id }}">
                    <div class="flex flex-wrap items-center gap-2">
                        <strong class="font-semibold">{{ $location->name }}</strong>
                        @if($location->id === $locationId)<x-filament::badge color="info">Local deste atendimento</x-filament::badge>@endif
                        <x-filament::badge color="gray">{{ $location->locationType?->name ?? $location->type->getLabel() }}</x-filament::badge>
                        @if(!$location->active)<x-filament::badge color="warning">Inativa</x-filament::badge>@endif
                        <div class="sm:ms-auto">{{ ($this->manageLocationAction)(['id' => $location->id]) }}</div>
                    </div>
                    <dl class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        @foreach(['code' => 'Código da instalação', 'external_code' => 'Código no cliente', 'vessel_type' => 'Tipo de embarcação', 'imo_number' => 'Número IMO', 'responsible_name' => 'Responsável no local'] as $field => $label)
                            @if(filled($location->$field))
                                <div><dt>{{ $label }}</dt><dd>{{ $location->$field }}</dd></div>
                            @endif
                        @endforeach
                        @if(filled($location->phone) || filled($location->email))
                            @include('filament.service-cases.customer-channels', ['person' => $location])
                        @endif
                        @if(filled($address = CustomerResource::addressSummary($location->address)))
                            <div class="col-span-full"><dt>Endereço</dt><dd>{{ $address }}</dd></div>
                        @endif
                        @if(filled($location->notes))
                            <div class="sm:col-span-2"><dt>Observações</dt><dd class="whitespace-pre-line">{{ $location->notes }}</dd></div>
                        @endif
                    </dl>
                </div>
            @empty
                <p>Nenhuma unidade ou instalação adicional.</p>
            @endforelse
        </div>
    </x-filament::section>
</div>
