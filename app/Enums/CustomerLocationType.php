<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Str;

enum CustomerLocationType: string implements HasLabel
{
    case Site = 'site';
    case Vessel = 'vessel';
    case Facility = 'facility';
    case Other = 'other';

    public static function classify(string $name): self
    {
        return match (Str::lower(Str::ascii($name))) {
            'embarcacao' => self::Vessel,
            'endereco / unidade', 'unidade empresarial' => self::Site,
            'instalacao' => self::Facility,
            default => self::Other,
        };
    }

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
