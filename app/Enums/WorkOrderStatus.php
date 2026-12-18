<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum WorkOrderStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Open = 'open';

    public function getLabel(): string
    {
        return $this === self::Draft ? 'Rascunho' : 'Liberada';
    }

    public function getColor(): string
    {
        return $this === self::Draft ? 'warning' : 'success';
    }
}
