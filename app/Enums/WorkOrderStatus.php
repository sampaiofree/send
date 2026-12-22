<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum WorkOrderStatus: string implements HasColor, HasLabel
{
    case Cancelled = 'cancelled';
    case Draft = 'draft';
    case Open = 'open';
    case InProgress = 'in_progress';
    case Completed = 'completed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cancelled => 'Cancelada',
            self::Draft => 'Rascunho',
            self::Open => 'Liberada',
            self::InProgress => 'Em execução',
            self::Completed => 'Concluída',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Cancelled => 'danger',
            self::Draft => 'warning',
            self::Open => 'success',
            self::InProgress => 'info',
            self::Completed => 'success',
        };
    }
}
