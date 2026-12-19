<?php

namespace App\Services\Customers;

use App\Enums\CustomerLocationType;
use App\Enums\CustomerPersonType;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CustomerData
{
    public static function profile(array $data): array
    {
        if (is_string($data['tax_id'] ?? null)) {
            $original = trim($data['tax_id']);
            $normalized = TaxIdentifier::normalize($original);
            if ($original !== '' && $normalized === '') {
                throw ValidationException::withMessages(['tax_id' => 'CPF ou CNPJ inválido.']);
            }
            $data['tax_id'] = $normalized === '' ? null : $normalized;
        }
        $validated = Validator::make($data, [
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
            'new_locations.*' => ['required', 'array:name,type,customer_location_type_id,address,notes,external_code,vessel_type,imo_number,responsible_name,phone,email'],
        ], [
            ...PhoneNumbers::messages(),
            'person_type.enum' => 'Selecione um tipo de pessoa válido.',
            'primary_address.array' => 'Informe o endereço principal nos campos do cadastro.',
            'new_contacts.*.array' => 'Informe o contato nos campos do cadastro.',
            'new_locations.*.array' => 'Informe a localização nos campos do cadastro.',
        ])->validate();

        $type = $validated['person_type'] instanceof CustomerPersonType ? $validated['person_type'] : CustomerPersonType::from($validated['person_type']);
        if (filled($validated['tax_id'] ?? null) && ! TaxIdentifier::valid($validated['tax_id'], $type)) {
            throw ValidationException::withMessages(['tax_id' => $type === CustomerPersonType::Individual ? 'CPF inválido.' : 'CNPJ inválido.']);
        }

        if (array_key_exists('phones', $validated)) {
            $validated['phones'] = PhoneNumbers::normalize($validated['phones'] ?? []);
        }

        return $validated;
    }

    public static function contact(array $data): array
    {
        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            ...PhoneNumbers::rules(),
            'notes' => ['nullable', 'string', 'max:10000'],
        ], PhoneNumbers::messages())->validate();
        if (array_key_exists('phones', $validated)) {
            $validated['phones'] = PhoneNumbers::normalize($validated['phones'] ?? []);
        }

        return $validated;
    }

    public static function location(array $data): array
    {
        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required_without:customer_location_type_id', Rule::enum(CustomerLocationType::class)],
            'customer_location_type_id' => ['required_without:type', 'integer', 'min:1'],
            'external_code' => ['nullable', 'string', 'max:160'],
            'vessel_type' => ['nullable', 'string', 'max:160'],
            'imo_number' => ['nullable', 'string', 'max:160'],
            'responsible_name' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:255'],
            ...self::addressRules('address'),
            'notes' => ['nullable', 'string', 'max:10000'],
        ], [
            'type.enum' => 'Selecione um tipo de localização válido.',
            'address.array' => 'Informe o endereço nos campos do cadastro.',
        ])->validate();

        $validated['address'] = self::normalizeAddress($validated['address'] ?? null);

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
