@php
    use App\Enums\CustomerPersonType;
    use App\Filament\Resources\CustomerResource;
    use App\Services\Customers\PhoneNumbers;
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
    <x-filament::section compact collapsible :has-content-el="false" class="case-client-records"
        heading="Pessoas de contato ({{ $contacts->count() }})" icon="heroicon-o-users">
        <x-slot name="afterHeader">{{ $this->manageContactAction }}</x-slot>
        @if($contacts->isEmpty())
            <p class="p-4">Nenhum contato cadastrado.</p>
        @else
            <table aria-label="Pessoas de contato">
                <thead>
                    <tr>
                        <th scope="col">Contato</th>
                        <th scope="col">Telefone</th>
                        <th scope="col">E-mail</th>
                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($contacts as $contact)
                        @php
                            $phones = PhoneNumbers::display($contact->phones, $contact->phone);
                            $firstPhone = $phones[0] ?? null;
                        @endphp
                        <tr wire:key="case-contact-{{ $contact->id }}" data-case-contact="{{ $contact->id }}">
                            <th scope="row">
                                <strong class="font-semibold">{{ $contact->name }}</strong>
                                @if(filled($contact->position))
                                    <span class="block text-gray-600 dark:text-gray-400">{{ $contact->position }}</span>
                                @endif
                                <div class="case-client-badges">
                                    @if($contact->id === $contactId)
                                        <x-filament::badge color="info">Solicitante deste atendimento</x-filament::badge>
                                    @endif
                                    @if(!$contact->active)
                                        <x-filament::badge color="gray">Inativo</x-filament::badge>
                                    @elseif($contact->is_primary)
                                        <x-filament::badge>Principal</x-filament::badge>
                                    @endif
                                </div>
                            </th>
                            <td>
                                <span class="case-client-label" aria-hidden="true">Telefone</span>
                                @if($firstPhone && preg_match('/^\+[0-9 ().-]+$/D', $firstPhone))
                                    <a href="tel:+{{ preg_replace('/\D/', '', $firstPhone) }}">{{ $firstPhone }}</a>
                                @else
                                    {{ $firstPhone ?? '—' }}
                                @endif
                                @if(count($phones) > 1)
                                    <x-filament::badge color="gray" size="sm">
                                        +{{ count($phones) - 1 }}
                                        <span class="sr-only">{{ count($phones) === 2 ? 'telefone adicional' : 'telefones adicionais' }} nos detalhes</span>
                                    </x-filament::badge>
                                @endif
                            </td>
                            <td>
                                <span class="case-client-label" aria-hidden="true">E-mail</span>
                                @if(filled($contact->email))
                                    <a href="mailto:{{ $contact->email }}">{{ $contact->email }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                <div class="case-client-actions">
                                    {{ ($this->viewContactAction)(['id' => $contact->id]) }}
                                    {{ ($this->manageContactAction)(['id' => $contact->id]) }}
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>
    <x-filament::section compact collapsible :has-content-el="false" class="case-client-records"
        heading="Unidades e instalações ({{ $locations->count() }})" icon="heroicon-o-building-office-2">
        <x-slot name="afterHeader">{{ $this->manageLocationAction }}</x-slot>
        @if($locations->isEmpty())
            <p class="p-4">Nenhuma unidade ou instalação adicional.</p>
        @else
            <table aria-label="Unidades e instalações">
                <thead>
                    <tr>
                        <th scope="col">Unidade</th>
                        <th scope="col">Tipo</th>
                        <th scope="col">Cidade/UF</th>
                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($locations as $location)
                        <tr wire:key="case-location-{{ $location->id }}" data-case-location="{{ $location->id }}">
                            <th scope="row">
                                <strong class="font-semibold">{{ $location->name }}</strong>
                                <div class="case-client-badges">
                                    @if($location->id === $locationId)
                                        <x-filament::badge color="info">Local deste atendimento</x-filament::badge>
                                    @endif
                                    @if(!$location->active)
                                        <x-filament::badge color="warning">Inativa</x-filament::badge>
                                    @endif
                                </div>
                            </th>
                            <td>
                                <span class="case-client-label" aria-hidden="true">Tipo</span>
                                {{ $location->type_name ?: '—' }}
                            </td>
                            <td>
                                <span class="case-client-label" aria-hidden="true">Cidade/UF</span>
                                {{ implode(' / ', array_filter([$location->address['city'] ?? null, $location->address['state'] ?? null], filled(...))) ?: '—' }}
                            </td>
                            <td>
                                <div class="case-client-actions">
                                    {{ ($this->viewLocationAction)(['id' => $location->id]) }}
                                    {{ ($this->manageLocationAction)(['id' => $location->id]) }}
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>
</div>
