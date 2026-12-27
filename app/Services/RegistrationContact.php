<?php

namespace App\Services;

use App\Services\Company\LocationCatalog;
use App\Services\Customers\PhoneNumbers;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

final class RegistrationContact
{
    public static function validateEmail(Validator $validator, ?string $previous): void
    {
        $email = $validator->getData()['email'] ?? null;
        if (is_string($email) && filled($email) && ! $validator->errors()->has('email') && $email !== $previous
            && ! self::validDomain(Str::afterLast($email, '@'))) {
            $validator->errors()->add('email', 'Informe um e-mail válido, como contato@empresa.com.br.');
        }
    }

    public static function validDomain(string $host): bool
    {
        if ($host === '') {
            return false;
        }

        $domain = idn_to_ascii($host);

        return $domain && preg_match('/\.[a-z][a-z0-9-]+$/iD', $domain)
            && filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME);
    }

    public static function postalCode(Validator $validator, string $key, ?array $previousAddress): ?string
    {
        $address = $validator->getData()[$key] ?? null;
        $code = $address['postal_code'] ?? null;
        if (! is_string($code) || blank($code) || $validator->errors()->hasAny(["$key.postal_code", "$key.country"])) {
            return null;
        }
        if (! LocationCatalog::isBrazil($address['country'] ?? null)) {
            return $code;
        }

        $previous = $previousAddress['postal_code'] ?? null;
        if (is_string($previous) && LocationCatalog::isBrazil($previousAddress['country'] ?? null)
            && ($code === $previous || (preg_match('/^[0-9]{5}-?[0-9]{3}$/D', $code) && str_replace('-', '', $code) === str_replace('-', '', $previous)))) {
            return $previous;
        }
        if (! preg_match('/^[0-9]{5}-?[0-9]{3}$/D', $code)) {
            $validator->errors()->add("$key.postal_code", 'Informe os oito números do CEP, como 01001-000.');

            return null;
        }

        return str_replace('-', '', $code);
    }

    public static function phone(Validator $validator, ?string $previous, ?array $previousAddress, bool $allowForeignPrefix = false): ?string
    {
        $data = $validator->getData();
        $phone = $data['phone'] ?? null;
        if (! is_string($phone) || blank($phone) || $validator->errors()->hasAny(['phone', 'address.country'])) {
            return null;
        }

        $address = array_key_exists('address', $data) ? $data['address'] : $previousAddress;
        $brazil = LocationCatalog::isBrazil($address['country'] ?? null);
        $number = PhoneNumbers::brazilianDigits($phone);
        if ($previous !== null && $brazil === LocationCatalog::isBrazil($previousAddress['country'] ?? null)
            && ($phone === $previous || ($brazil && $number === PhoneNumbers::brazilianDigits($previous)))) {
            return $previous;
        }

        if (! $brazil) {
            if (! preg_match('/^\+?[0-9(). -]+$/D', $phone) || ! preg_match('/[0-9]/', $phone)) {
                $validator->errors()->add('phone', 'Informe um telefone com números e pontuação válida.');
            }

            return $phone;
        }
        if ($allowForeignPrefix && str_starts_with($number, '+') && PhoneNumbers::fromLegacy($phone)) {
            return $phone;
        }
        if (! preg_match('/^[0-9]{10,11}$/D', $number)
            || (PhoneNumbers::fromLegacy('+55'.$number)[0]['number'] ?? null) !== '55'.$number) {
            $validator->errors()->add('phone', 'Informe um telefone válido com DDD, como (11) 3456-7890 ou (11) 91234-5678.');
        }

        return $number;
    }
}
