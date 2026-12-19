<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AssetCustodyEventType: string implements HasColor, HasLabel
{
    case Received = 'received';
    case ConditionChecked = 'condition_checked';
    case Released = 'released';
    case Returned = 'returned';

    public function getLabel(): string
    {
        return match ($this) {
            self::Received => 'Recebido',
            self::ConditionChecked => 'Conferido',
            self::Released => 'Liberado para devolução',
            self::Returned => 'Devolvido',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Received => 'info',
            self::ConditionChecked => 'primary',
            self::Released => 'warning',
            self::Returned => 'success',
        };
    }

    public function permits(self $next): bool
    {
        return match ($this) {
            self::Received => in_array($next, [self::ConditionChecked, self::Released, self::Returned], true),
            self::ConditionChecked => in_array($next, [self::Released, self::Returned], true),
            self::Released => $next === self::Returned,
            self::Returned => $next === self::Received,
        };
    }
}
