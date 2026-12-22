<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ServiceCaseStatus: string implements HasColor, HasLabel
{
    case Open = 'open';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Open => 'Aberto',
            self::Completed => 'Concluído',
            self::Cancelled => 'Cancelado',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'success',
            self::Completed => 'info',
            self::Cancelled => 'danger',
        };
    }
}
