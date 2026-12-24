<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum WorkOrderStatus: string implements HasColor, HasLabel
{
    case AwaitingOpening = 'awaiting_opening';
    case Planning = 'draft';
    case Open = 'open';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function isBeforeRelease(): bool
    {
        return in_array($this, [self::AwaitingOpening, self::Planning], true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Cancelled => 'Cancelada',
            self::AwaitingOpening => 'Aguardando abertura',
            self::Planning => 'Em planejamento',
            self::Open => 'Liberada',
            self::InProgress => 'Em execução',
            self::Completed => 'Concluída',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Cancelled => 'danger',
            self::AwaitingOpening => 'warning',
            self::Planning => 'info',
            self::Open => 'success',
            self::InProgress => 'info',
            self::Completed => 'success',
        };
    }
}
