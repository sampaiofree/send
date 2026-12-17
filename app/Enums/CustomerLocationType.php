<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CustomerLocationType: string implements HasLabel
{
    case Site = 'site';
    case Vessel = 'vessel';
    case Facility = 'facility';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Site => 'Endereço / unidade',
            self::Vessel => 'Embarcação',
            self::Facility => 'Instalação',
            self::Other => 'Outro',
        };
    }
}
