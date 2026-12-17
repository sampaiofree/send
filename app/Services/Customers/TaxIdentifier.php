<?php

namespace App\Services\Customers;

use App\Enums\CustomerPersonType;

final class TaxIdentifier
{
    public static function normalize(string $value): string
    {
        return strtoupper(preg_replace('/[.\/\s-]/', '', $value));
    }

    public static function format(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return match (strlen($value)) {
            11 => preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $value),
            14 => preg_replace('/^([A-Z0-9]{2})([A-Z0-9]{3})([A-Z0-9]{3})([A-Z0-9]{4})(\d{2})$/', '$1.$2.$3/$4-$5', $value),
            default => $value,
        };
    }

    public static function valid(string $value, CustomerPersonType $type): bool
    {
        $value = self::normalize($value);
        if ($type === CustomerPersonType::Individual) {
            if (! preg_match('/^[0-9]{11}$/D', $value) || count(array_unique(str_split($value))) === 1) {
                return false;
            }

            $base = substr($value, 0, 9);
            $first = self::digit($base, range(10, 2));
            $second = self::digit($base.$first, range(11, 2));

            return substr($value, 9) === (string) $first.$second;
        }

        if (! preg_match('/^[A-Z0-9]{12}[0-9]{2}$/D', $value) || count(array_unique(str_split($value))) === 1) {
            return false;
        }

        $base = substr($value, 0, 12);
        $first = self::digit($base, [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
        $second = self::digit($base.$first, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);

        return substr($value, 12) === (string) $first.$second;
    }

    private static function digit(string $base, array $weights): int
    {
        $sum = 0;
        foreach ($weights as $index => $weight) {
            $sum += (ord($base[$index]) - 48) * $weight;
        }
        $remainder = $sum % 11;

        return $remainder < 2 ? 0 : 11 - $remainder;
    }
}
