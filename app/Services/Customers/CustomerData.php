<?php

namespace App\Services\Customers;

use App\Enums\CustomerLocationType;
use App\Enums\CustomerPersonType;
use App\Models\Customer;
use App\Models\CustomerLocation;
use App\Services\RegistrationContact;
use App\Services\RegistrationNames;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CustomerData
{
    public static function profile(array $data, ?Customer $current = null, ?array $previousAddress = null): array
    {
        $data = RegistrationNames::normalize($data);
        if (is_string($data['tax_id'] ?? null)) {
            $original = mb_trim($data['tax_id']);
            $normalized = TaxIdentifier::normalize($original);
            if ($original !== '' && $normalized === '') {
                throw ValidationException::withMessages(['tax_id' => 'CPF ou CNPJ inválido.']);
            }
            $data['tax_id'] = $normalized === '' ? null : $normalized;
        }
        $validator = Validator::make($data, [
            'person_type' => ['required', Rule::enum(CustomerPersonType::class)],
            'legal_name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            ...PhoneNumbers::rules(),
            'notes' => ['nullable', 'string', 'max:10000'],
            ...self::addressRules('primary_address'),
            'new_contacts' => ['nullable', 'array', 'max:50'],
            'new_contacts.*' => ['required', 'array:name,position,email,phones,notes'],
            'new_locations' => ['nullable', 'array', 'max:50'],
            'new_locations.*' => ['required', 'array:name,type,type_name,address,notes,external_code,vessel_type,imo_number,responsible_name,phone,email'],
        ], [
            ...PhoneNumbers::messages(),
            'person_type.enum' => 'Selecione um tipo de pessoa válido.',
            'primary_address.array' => 'Informe o endereço principal nos campos do cadastro.',
            'new_contacts.*.array' => 'Informe o contato nos campos do cadastro.',
            'new_locations.*.array' => 'Informe a localização nos campos do cadastro.',
        ]);
        RegistrationContact::validateEmail($validator, $current?->email);
        $postalCode = RegistrationContact::postalCode($validator, 'primary_address', $previousAddress);
        $validated = $validator->validated();
        if (isset($validated['primary_address']['postal_code'])) {
            $validated['primary_address']['postal_code'] = $postalCode;
        }

        $type = $validated['person_type'] instanceof CustomerPersonType ? $validated['person_type'] : CustomerPersonType::from($validated['person_type']);
        if (isset($validated['tax_id']) && $current?->person_type === $type && $current->tax_id !== null
            && TaxIdentifier::normalize($current->tax_id) === $validated['tax_id']) {
            $validated['tax_id'] = $current->tax_id;
        } elseif (filled($validated['tax_id'] ?? null) && ! TaxIdentifier::valid($validated['tax_id'], $type)) {
            throw ValidationException::withMessages(['tax_id' => $type === CustomerPersonType::Individual ? 'CPF inválido.' : 'CNPJ inválido.']);
        }

        if (array_key_exists('phones', $validated)) {
            $validated['phones'] = PhoneNumbers::normalize($validated['phones'] ?? []);
        }

        return $validated;
    }

    public static function contact(array $data, ?string $previousEmail = null): array
    {
        $validator = Validator::make(RegistrationNames::normalize($data), [
            'name' => ['required', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            ...PhoneNumbers::rules(),
            'notes' => ['nullable', 'string', 'max:10000'],
        ], PhoneNumbers::messages());
        RegistrationContact::validateEmail($validator, $previousEmail);
        $validated = $validator->validated();
        if (array_key_exists('phones', $validated)) {
            $validated['phones'] = PhoneNumbers::normalize($validated['phones'] ?? []);
        }

        return $validated;
    }

    public static function location(array $data, ?CustomerLocation $current = null): array
    {
        // Older callers still supply the classification instead of a display name.
        if (! array_key_exists('type_name', $data)) {
            $legacy = $data['type'] ?? null;
            $type = is_string($legacy) ? CustomerLocationType::tryFrom($legacy) : $legacy;
            if ($type instanceof CustomerLocationType) {
                $data['type_name'] = $current?->type === $type ? $current->type_name : $type->getLabel();
            }
        }
        if (is_string($data['type_name'] ?? null)) {
            $data['type_name'] = Str::squish($data['type_name']);
        }
        $validator = Validator::make(RegistrationNames::normalize($data), [
            'name' => ['required', 'string', 'max:255'],
            'type_name' => ['required', 'string', 'max:160'],
            'customer_location_type_id' => ['prohibited'],
            'external_code' => ['nullable', 'string', 'max:160'],
            'vessel_type' => ['nullable', 'string', 'max:160'],
            'imo_number' => ['nullable', 'string', 'max:160'],
            'responsible_name' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:255'],
            ...self::addressRules('address'),
            'notes' => ['nullable', 'string', 'max:10000'],
        ], [
            'type_name.required' => 'Informe o tipo de instalação.',
            'type_name.string' => 'Informe o tipo de instalação em texto.',
            'type_name.max' => 'O tipo de instalação deve ter até 160 caracteres.',
            'customer_location_type_id.prohibited' => 'Reabra o cadastro e informe o tipo de instalação em texto.',
            'address.array' => 'Informe o endereço nos campos do cadastro.',
        ]);

        RegistrationContact::validateEmail($validator, $current?->email);
        $phone = RegistrationContact::phone($validator, $current?->phone, $current?->address, allowForeignPrefix: true);
        $postalCode = RegistrationContact::postalCode($validator, 'address', $current?->address);
        $validated = $validator->validated();
        unset($validated['customer_location_type_id']);
        $validated['type'] = $current?->type_name === $validated['type_name']
            ? $current->type
            : CustomerLocationType::classify($validated['type_name']);
        if (isset($validated['phone'])) {
            $validated['phone'] = $phone;
        }
        if (isset($validated['address']['postal_code'])) {
            $validated['address']['postal_code'] = $postalCode;
        }
        if (array_key_exists('address', $validated)) {
            $validated['address'] = self::normalizeAddress($validated['address']);
        }

        return $validated;
    }

    public static function normalizeAddress(?array $address): ?array
    {
        $address = array_filter(array_map(fn ($value) => is_string($value) ? trim($value) : $value, $address ?? []), fn ($value) => filled($value));

        return $address === [] ? null : $address;
    }

    private static function addressRules(string $key): array
    {
        return [
            $key => ['nullable', 'array:street,number,complement,district,city,state,postal_code,country'],
            "$key.street" => ['nullable', 'string', 'max:255'],
            "$key.number" => ['nullable', 'string', 'max:40'],
            "$key.complement" => ['nullable', 'string', 'max:120'],
            "$key.district" => ['nullable', 'string', 'max:120'],
            "$key.city" => ['nullable', 'string', 'max:120'],
            "$key.state" => ['nullable', 'string', 'max:60'],
            "$key.postal_code" => ['nullable', 'string', 'max:20'],
            "$key.country" => ['nullable', 'string', 'max:80'],
        ];
    }
}
