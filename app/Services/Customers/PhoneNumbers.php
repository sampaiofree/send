<?php

namespace App\Services\Customers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use Locale;

final class PhoneNumbers
{
    public static function countryOptions(): array
    {
        $util = PhoneNumberUtil::getInstance();
        $options = [];
        foreach ($util->getSupportedRegions() as $region) {
            $flag = mb_chr(0x1F1E6 + ord($region[0]) - 65).mb_chr(0x1F1E6 + ord($region[1]) - 65);
            $options[$region] = $flag.' '.Locale::getDisplayRegion('und_'.$region, 'pt_BR').' (+'.$util->getCountryCodeForRegion($region).')';
        }
        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return ['BR' => $options['BR']] + $options;
    }

    public static function rules(): array
    {
        return [
            'phones' => ['nullable', 'array'],
            'phones.*' => ['required', 'array:country,number'],
            'phones.*.country' => ['required', 'string', 'size:2'],
            'phones.*.number' => ['required', 'string', 'max:24'],
        ];
    }

    public static function messages(): array
    {
        return [
            'phones.*.country.required' => 'Selecione o país e o DDI.',
            'phones.*.country.size' => 'Selecione um país válido.',
            'phones.*.number.required' => 'Informe o DDD e o número.',
            'phones.*.number.max' => 'Confira o DDD e o número do telefone.',
            'phones.*.number.string' => 'Informe somente números, incluindo o DDD.',
        ];
    }

    public static function brazilianDigits(string $phone): string
    {
        $number = str_replace(['(', ')', ' ', '.', '-'], '', $phone);

        return str_starts_with($number, '+55') ? substr($number, 3) : $number;
    }

    public static function normalize(array $phones): array
    {
        $util = PhoneNumberUtil::getInstance();
        $normalized = [];
        foreach ($phones as $index => $phone) {
            $country = $phone['country'];
            $national = $country === 'BR' ? self::brazilianDigits($phone['number']) : $phone['number'];
            $ddi = $util->getCountryCodeForRegion($country);
            if (! $ddi || ! in_array($country, $util->getSupportedRegions(), true)) {
                throw ValidationException::withMessages(["phones.$index.country" => 'Selecione um país válido.']);
            }

            if (! preg_match('/^[0-9]{1,15}$/D', $national)) {
                throw ValidationException::withMessages(["phones.$index.number" => 'Informe somente números, incluindo o DDD quando aplicável.']);
            }

            try {
                $parsed = $util->parse('+'.$ddi.$national, null);
                if (! $util->isValidNumberForRegion($parsed, $country) || $util->getNationalSignificantNumber($parsed) !== $national) {
                    throw new NumberParseException(NumberParseException::NOT_A_NUMBER, 'Invalid national number');
                }
                $number = substr($util->format($parsed, PhoneNumberFormat::E164), 1);
            } catch (NumberParseException) {
                throw ValidationException::withMessages(["phones.$index.number" => 'Informe um telefone válido para o país selecionado, incluindo o DDD quando aplicável.']);
            }

            if (in_array($number, array_column($normalized, 'number'), true)) {
                throw ValidationException::withMessages(["phones.$index.number" => 'Esse telefone já foi adicionado.']);
            }
            $normalized[] = ['country' => $country, 'number' => $number];
        }

        return $normalized;
    }

    public static function fromLegacy(?string $value): ?array
    {
        if (! filled($value) || ! preg_match('/^[+0-9().\s-]+$/D', $value)) {
            return null;
        }
        $util = PhoneNumberUtil::getInstance();
        try {
            $number = $util->parse($value, 'BR');
            $region = $util->getRegionCodeForNumber($number);
            if ($region === null || ! $util->isValidNumberForRegion($number, $region) || $number->hasExtension()) {
                return null;
            }

            return [['country' => $region, 'number' => substr($util->format($number, PhoneNumberFormat::E164), 1)]];
        } catch (NumberParseException) {
            return null;
        }
    }

    public static function formValues(?array $phones, ?string $legacy = null): array
    {
        $util = PhoneNumberUtil::getInstance();

        return array_map(function (array $phone) use ($util): array {
            $ddi = (string) $util->getCountryCodeForRegion($phone['country']);

            return ['country' => $phone['country'], 'number' => substr($phone['number'], strlen($ddi))];
        }, $phones ?? self::fromLegacy($legacy) ?? []);
    }

    public static function display(?array $phones, ?string $legacy = null): array
    {
        if ($phones === null && filled($legacy)) {
            $phones = self::fromLegacy($legacy);
            if ($phones === null) {
                return ['Telefone anterior (a corrigir): '.$legacy];
            }
        }

        $util = PhoneNumberUtil::getInstance();

        return array_map(fn (array $phone): string => $util->format($util->parse('+'.$phone['number'], null), PhoneNumberFormat::INTERNATIONAL), $phones ?? []);
    }

    public static function search(Builder $query, string $search): Builder
    {
        if (! preg_match('/^[+0-9().\s-]+$/D', $search) || ($digits = preg_replace('/[^0-9]/', '', $search)) === '') {
            return $query->whereRaw('0 = 1');
        }

        return $query->where(function (Builder $query) use ($search, $digits): void {
            $query->whereRaw("JSON_SEARCH(phones, 'one', ?, NULL, '$[*].number') IS NOT NULL", ['%'.$digits.'%'])
                ->orWhere(fn (Builder $legacy) => $legacy->whereNull('phones')->where('phone', 'like', '%'.$search.'%'));
        });
    }
}
