<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum WorkOrderRevisionStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Released = 'released';
    case Superseded = 'superseded';
    case Abandoned = 'abandoned';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Em elaboração', self::Released => 'Liberada', self::Superseded => 'Substituída', self::Abandoned => 'Abandonada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'warning', self::Released => 'success', self::Superseded, self::Abandoned => 'gray',
        };
    }
}
