<?php

namespace App\Services\Company;

use Collator;
use Illuminate\Support\Str;
use ResourceBundle;

final class LocationCatalog
{
    private static function municipalities(): array
    {
        static $catalog;

        return $catalog ??= json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/data/ibge-municipalities.json'),
            true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array<string, string> Portuguese country and territory names by region code. */
    private static function regions(): array
    {
        static $regions;
        if ($regions !== null) {
            return $regions;
        }

        $regions = [];
        $countries = ResourceBundle::create('pt_BR', 'ICUDATA-region')->get('Countries');
        foreach ($countries as $code => $name) {
            // Skip geographical groupings, pseudo-locales and unknown regions.
            if (strlen((string) $code) === 2 && ! in_array($code, ['EU', 'EZ', 'QO', 'UN', 'XA', 'XB', 'ZZ'], true)) {
                $regions[$code] = $name;
            }
        }
        (new Collator('pt_BR'))->asort($regions);

        return $regions;
    }

    public static function countries(): array
    {
        $regions = self::regions();

        return ['Brasil' => 'Brasil'] + array_combine($regions, $regions);
    }

    public static function countryName(?string $country): ?string
    {
        if (blank($country)) {
            return null;
        }

        if (self::isBrazil($country)) {
            return 'Brasil';
        }

        $regions = self::regions();

        return $regions[strtoupper(trim($country))] ?? self::matchName($regions, $country);
    }

    public static function isBrazil(?string $country): bool
    {
        return blank($country) || in_array(strtoupper(Str::ascii(trim($country))), ['BR', 'BRA', 'BRASIL', 'BRAZIL'], true);
    }

    public static function stateCode(?string $state): ?string
    {
        if (blank($state)) {
            return null;
        }

        $code = strtoupper(trim($state));
        if (isset(self::municipalities()[$code])) {
            return $code;
        }

        $states = self::stateNames();
        $name = self::matchName($states, $state);

        return $name === null ? null : array_search($name, $states, true);
    }

    public static function states(): array
    {
        $states = [];
        foreach (self::municipalities() as $code => $entry) {
            $states[$code] = $entry['name'].' ('.$code.')';
        }

        return $states;
    }

    public static function stateNames(): array
    {
        return array_map(fn ($entry) => $entry['name'], self::municipalities());
    }

    public static function cities(?string $state): array
    {
        $code = self::stateCode($state);
        if ($code === null) {
            return [];
        }
        $cities = self::municipalities()[$code]['cities'];

        return array_combine($cities, $cities);
    }

    public static function cityName(?string $state, ?string $city): ?string
    {
        if (blank($city)) {
            return null;
        }

        return self::matchName(self::cities($state), $city);
    }

    private static function matchName(array $names, string $value): ?string
    {
        $value = trim($value);
        if (in_array($value, $names, true)) {
            return $value;
        }

        $normalized = Str::lower(Str::ascii($value));
        foreach ($names as $name) {
            if (Str::lower(Str::ascii($name)) === $normalized) {
                return $name;
            }
        }

        return null;
    }
}
