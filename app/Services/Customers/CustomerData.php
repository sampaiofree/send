<?php

namespace App\Services\Customers;

use App\Enums\CustomerLocationType;
use App\Enums\CustomerPersonType;
use App\Models\Customer;
use App\Models\CustomerLocation;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CustomerData
{
    public static function profile(array $data, ?Customer $customer): array
    {
        $tenantId = app(TenantContext::class)->tenantId();
        if (is_string($data['tax_id'] ?? null)) {
            $original = trim($data['tax_id']);
            $normalized = TaxIdentifier::normalize($original);
            if ($original !== '' && $normalized === '') {
                throw ValidationException::withMessages(['tax_id' => 'CPF ou CNPJ inválido.']);
            }
            $data['tax_id'] = $normalized === '' ? null : $normalized;
        }
        if (is_string($data['internal_code'] ?? null)) {
            $data['internal_code'] = trim($data['internal_code']);
        }

        $unique = Rule::unique('customers', 'internal_code')->where('tenant_id', $tenantId);
        if ($customer) {
            $unique->ignore($customer->id);
        }

        $validated = Validator::make($data, [
            'internal_code' => ['required', 'string', 'max:80', $unique],
            'person_type' => ['required', Rule::enum(CustomerPersonType::class)],
            'legal_name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:10000'],
            ...self::addressRules('primary_address'),
            'new_contacts' => ['nullable', 'array', 'max:50'],
            'new_contacts.*' => ['required', 'array:name,position,email,phone,notes'],
            'new_locations' => ['nullable', 'array', 'max:50'],
            'new_locations.*' => ['required', 'array:code,name,type,address,notes'],
        ], [
            'internal_code.unique' => 'Já existe um cliente com este código interno.',
            'person_type.enum' => 'Selecione um tipo de pessoa válido.',
            'primary_address.array' => 'Informe o endereço principal nos campos do cadastro.',
            'new_contacts.*.array' => 'Informe o contato nos campos do cadastro.',
            'new_locations.*.array' => 'Informe a localização nos campos do cadastro.',
        ])->validate();

        $type = $validated['person_type'] instanceof CustomerPersonType ? $validated['person_type'] : CustomerPersonType::from($validated['person_type']);
        if (filled($validated['tax_id'] ?? null) && ! TaxIdentifier::valid($validated['tax_id'], $type)) {
            throw ValidationException::withMessages(['tax_id' => $type === CustomerPersonType::Individual ? 'CPF inválido.' : 'CNPJ inválido.']);
        }

        return $validated;
    }

    public static function contact(array $data): array
    {
        return Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:10000'],
        ])->validate();
    }

    public static function location(Customer $customer, array $data, ?CustomerLocation $location): array
    {
        if (is_string($data['code'] ?? null)) {
            $data['code'] = trim($data['code']);
        }
        $unique = Rule::unique('customer_locations', 'code')->where('tenant_id', $customer->tenant_id)->where('customer_id', $customer->id);
        if ($location) {
            $unique->ignore($location->id);
        }

        $validated = Validator::make($data, [
            'code' => ['required', 'string', 'max:80', $unique],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(CustomerLocationType::class)],
            ...self::addressRules('address'),
            'notes' => ['nullable', 'string', 'max:10000'],
        ], [
            'code.unique' => 'Já existe uma localização com este código neste cliente.',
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
