<?php

namespace App\Services\Company;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class TenantProfile
{
    public static function validate(array $data, bool $creating = false): array
    {
        if (is_string($data['tax_id'] ?? null)) {
            $data['tax_id'] = strtoupper(preg_replace('/[.\/\s-]/', '', $data['tax_id']));
        }

        $rules = [
            'legal_name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:20', 'regex:/^[A-Z0-9]+$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'timezone' => ['required', 'timezone:all'],
            'address' => ['nullable', 'array:street,number,complement,district,city,state,postal_code,country'],
            'address.street' => ['nullable', 'string', 'max:255'],
            'address.number' => ['nullable', 'string', 'max:40'],
            'address.complement' => ['nullable', 'string', 'max:120'],
            'address.district' => ['nullable', 'string', 'max:120'],
            'address.city' => ['nullable', 'string', 'max:120'],
            'address.state' => ['nullable', 'string', 'max:60'],
            'address.postal_code' => ['nullable', 'string', 'max:20'],
            'address.country' => ['nullable', 'string', 'max:80'],
        ];

        if ($creating) {
            $rules['slug'] = ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                'not_regex:/^ui-preview(?:-|$)/', Rule::notIn(['login', 'logout', 'register', 'password-reset']), Rule::unique('tenants', 'slug')];
        }

        return Validator::make($data, $rules)->validate();
    }
}
