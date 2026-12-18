<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ServiceCompatibility: string implements HasLabel
{
    case All = 'all';
    case Specific = 'specific';

    public function getLabel(): string
    {
        return match ($this) {
            self::All => 'Sem restrição de tipo',
            self::Specific => 'Tipos específicos',
        };
    }
}
