<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ServiceBillingUnit: string implements HasLabel
{
    case Unit = 'unidade';
    case Hour = 'hora';
    case Day = 'diária';
    case Kilometer = 'km';

    public function getLabel(): string
    {
        return match ($this) {
            self::Unit => 'Unidade (por equipamento)',
            self::Hour => 'Hora',
            self::Day => 'Diária',
            self::Kilometer => 'Quilômetro (km)',
        };
    }
}
