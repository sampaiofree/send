<?php

namespace App\Filament\Pages\Preview;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PreviewStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case InProgress = 'in_progress';
    case Pending = 'pending';
    case Complete = 'complete';
    case Blocked = 'blocked';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::InProgress => 'Em andamento',
            self::Pending => 'Pendente',
            self::Complete => 'Concluído',
            self::Blocked => 'Impedido',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::InProgress => 'info',
            self::Pending => 'warning',
            self::Complete => 'success',
            self::Blocked => 'danger',
        };
    }
}
