<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CustomerPersonType: string implements HasLabel
{
    case Individual = 'individual';
    case Company = 'company';

    public function getLabel(): string
    {
        return match ($this) {
            self::Individual => 'Pessoa física',
            self::Company => 'Pessoa jurídica',
        };
    }
}
