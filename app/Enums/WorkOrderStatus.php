<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum WorkOrderStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Open = 'open';
    case InProgress = 'in_progress';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::Open => 'Liberada',
            self::InProgress => 'Em execução',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'warning',
            self::Open => 'success',
            self::InProgress => 'info',
        };
    }
}
