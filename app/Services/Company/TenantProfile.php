<?php

namespace App\Services\Company;

use App\Models\Tenant;
use App\Services\Customers\TaxIdentifier;
use App\Services\RegistrationNames;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class TenantProfile
{
    public static function validate(array $data, bool $creating = false, ?Tenant $current = null): array
    {
        $data = RegistrationNames::normalize($data);
        if (is_string($data['tax_id'] ?? null)) {
            $original = trim($data['tax_id']);
            $data['tax_id'] = TaxIdentifier::normalize($original);
            if ($data['tax_id'] === '') {
                $data['tax_id'] = $original === '' ? null : $original;
            }
        }

        if (is_string($data['state_registration'] ?? null)) {
            $data['state_registration'] = blank($data['state_registration']) ? null : trim($data['state_registration']);
        }

        if (is_string($data['website'] ?? null)) {
            $website = trim($data['website']);
            if ($website !== '' && ! preg_match('/^[a-z][a-z0-9+.-]*:/i', $website)) {
                $website = 'https://'.$website;
            }
            $data['website'] = $website === '' ? null : $website;
        }

        $rules = [
            'legal_name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:20', 'regex:/^[A-Z0-9]+$/'],
            'state_registration' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'string', 'max:255', 'url:http,https'],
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
                Rule::notIn(['login', 'logout', 'register', 'password-reset']), Rule::unique('tenants', 'slug')];
        }

        $validator = Validator::make($data, $rules, [
            'tax_id.regex' => 'Informe um CNPJ válido.',
            'website.url' => 'Informe um site válido, como www.empresa.com.br.',
            'website.max' => 'O endereço do site deve ter até 255 caracteres, incluindo o protocolo.',
        ]);

        return CompanyFields::validate($validator, $current ?? new Tenant);
    }
}
