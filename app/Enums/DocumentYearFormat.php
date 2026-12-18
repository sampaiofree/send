<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DocumentYearFormat: string implements HasLabel
{
    case None = 'none';
    case Short = 'yy';
    case Full = 'yyyy';

    public function getLabel(): string
    {
        return match ($this) {
            self::None => 'Sem ano',
            self::Short => 'Dois dígitos (AA)',
            self::Full => 'Quatro dígitos (AAAA)',
        };
    }
}
