<?php

namespace App\Services\Company;

use App\Enums\CustomerPersonType;
use App\Models\Tenant;
use App\Services\Customers\TaxIdentifier;
use App\Services\RegistrationContact;
use Illuminate\Validation\Validator;

final class CompanyFields
{
    public static function validate(Validator $validator, Tenant $current): array
    {
        $data = $validator->getData();
        $errors = $validator->errors();
        $address = array_key_exists('address', $data) ? $data['address'] : $current->address;
        $brazil = LocationCatalog::isBrazil($errors->has('address.country') ? null : ($address['country'] ?? null));
        $stateCode = $brazil && ! $errors->has('address.state') ? LocationCatalog::stateCode($address['state'] ?? null) : null;
        $sameCountryFormat = $brazil === LocationCatalog::isBrazil($current->address['country'] ?? null);
        $sameState = $sameCountryFormat && $stateCode === LocationCatalog::stateCode($current->address['state'] ?? null);

        $taxId = $data['tax_id'] ?? null;
        if (is_string($taxId) && ! $errors->has('tax_id') && $taxId !== $current->tax_id
            && ! TaxIdentifier::valid($taxId, CustomerPersonType::Company)) {
            $errors->add('tax_id', 'Informe um CNPJ válido com 14 posições, incluindo os dois dígitos verificadores.');
        }

        RegistrationContact::validateEmail($validator, $current->email);

        $website = $data['website'] ?? null;
        if (is_string($website) && ! $errors->has('website') && $website !== $current->website) {
            $url = parse_url($website);
            if (! $url || isset($url['user']) || ! RegistrationContact::validDomain($url['host'] ?? '')) {
                $errors->add('website', 'Informe um site válido, como www.empresa.com.br.');
            }
        }

        // A visual mask must not rewrite or invalidate unchanged legacy data.
        $registration = $data['state_registration'] ?? null;
        if (is_string($registration) && ! $errors->has('state_registration')) {
            $number = TaxIdentifier::normalize($registration);
            if ($sameState && $current->state_registration !== null && $number === TaxIdentifier::normalize($current->state_registration)) {
                $registration = $current->state_registration;
            } elseif (! preg_match('/^P?[0-9.\/-]+$/iD', $registration) || ! self::validRegistration($number, $stateCode)) {
                $errors->add('state_registration', $stateCode
                    ? "Confira o formato da Inscrição Estadual para {$stateCode}."
                    : 'Informe a Inscrição Estadual com números e pontuação válida.');
            }
        }

        $phone = RegistrationContact::phone($validator, $current->phone, $current->address,
            allowForeignPrefix: ! array_key_exists('address', $data) && blank($address['country'] ?? null));
        $postalCode = RegistrationContact::postalCode($validator, 'address', $current->address);

        if (is_array($data['address'] ?? null) && ! $errors->hasAny(['address.country', 'address.state', 'address.city'])) {
            $address = self::validateLocation($validator, $address, $current->address ?? []);
        }

        $profile = $validator->validated();
        if (isset($profile['address'])) {
            $profile['address'] = $address;
        }
        if (isset($profile['state_registration'])) {
            $profile['state_registration'] = $registration;
        }
        if (isset($profile['phone'])) {
            $profile['phone'] = $phone;
        }
        if (isset($profile['address']['postal_code'])) {
            $profile['address']['postal_code'] = $postalCode;
        }

        return $profile;
    }

    private static function validateLocation(Validator $validator, array $address, array $previous): array
    {
        $country = $address['country'] ?? null;
        $oldCountry = $previous['country'] ?? null;
        if (filled($country) && $country !== $oldCountry) {
            $name = LocationCatalog::countryName($country);
            if ($name === null) {
                $validator->errors()->add('address.country', 'Selecione um país da lista.');
            } else {
                $address['country'] = $name === LocationCatalog::countryName($oldCountry) ? $oldCountry : $name;
            }
        }
        if (! LocationCatalog::isBrazil($country)) {
            return $address;
        }

        $state = $address['state'] ?? null;
        $city = $address['city'] ?? null;
        $code = LocationCatalog::stateCode($state);
        $oldState = $previous['state'] ?? null;
        $oldCity = $previous['city'] ?? null;
        // An unrelated edit must preserve former spellings, even for places absent from the catalog.
        $sameState = LocationCatalog::isBrazil($oldCountry)
            && ($state === $oldState || ($code !== null && $code === LocationCatalog::stateCode($oldState)));
        if (filled($state)) {
            if (! $sameState && $code === null) {
                $validator->errors()->add('address.state', 'Selecione um estado brasileiro da lista.');
            } else {
                $address['state'] = $sameState ? $oldState : $code;
            }
        }
        if (filled($city) && ! ($sameState && $city === $oldCity)) {
            $name = LocationCatalog::cityName($code, $city);
            if ($name === null) {
                $validator->errors()->add('address.city', $code
                    ? 'Selecione uma cidade do estado informado.'
                    : 'Selecione o estado antes de informar a cidade.');
            } else {
                $address['city'] = $sameState && $name === LocationCatalog::cityName($code, $oldCity) ? $oldCity : $name;
            }
        }

        return $address;
    }

    private static function validRegistration(string $number, ?string $state): bool
    {
        if (! $state) {
            return (bool) preg_match('/^(?:[0-9]+|P[0-9]{12})$/D', $number);
        }

        $pattern = preg_replace('/[0-9]/', '0', $number);
        foreach (BrazilianMasks::registrations()[$state] as $mask) {
            if ($pattern === TaxIdentifier::normalize($mask)) {
                return true;
            }
        }

        return false;
    }
}
