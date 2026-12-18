<?php

namespace App\Enums;

enum IssuanceScope: string
{
    case Shared = 'default';
    case Accredited = 'accredited';
    case NonAccredited = 'non_accredited';

    public function label(): string
    {
        return match ($this) {
            self::Shared => 'Sequência de numeração',
            self::Accredited => 'Certificados acreditados',
            self::NonAccredited => 'Certificados não acreditados',
        };
    }

    public static function forMode(bool $split): array
    {
        return $split ? [self::Accredited, self::NonAccredited] : [self::Shared];
    }
}
