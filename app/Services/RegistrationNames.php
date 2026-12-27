<?php

namespace App\Services;

final class RegistrationNames
{
    public static function normalize(array $data): array
    {
        foreach (['legal_name', 'trade_name', 'name', 'responsible_name'] as $field) {
            if (is_string($data[$field] ?? null)) {
                $name = mb_ltrim($data[$field]);
                $data[$field] = $name === '' ? null : $name;
            }
        }

        return $data;
    }
}
