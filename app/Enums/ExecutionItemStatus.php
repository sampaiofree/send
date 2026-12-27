<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ExecutionItemStatus: string implements HasColor, HasLabel
{
    case Cancelled = 'cancelled';
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Performed = 'performed';
    case NotPerformed = 'not_performed';
    case Interrupted = 'interrupted';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cancelled => 'Cancelada por engano', self::Pending => 'Pendente',
            self::InProgress => 'Em execução',
            self::Performed => 'Executado',
            self::NotPerformed => 'Não realizado',
            self::Interrupted => 'Interrompido',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Cancelled, self::Pending => 'gray',
            self::InProgress => 'info',
            self::Performed => 'success',
            self::NotPerformed, self::Interrupted => 'warning',
        };
    }

    public function final(): bool
    {
        return in_array($this, [self::Cancelled, self::Performed, self::NotPerformed, self::Interrupted], true);
    }
}
