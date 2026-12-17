<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum SpecificationType: string implements HasLabel
{
    case Text = 'string';
    case Integer = 'integer';
    case Decimal = 'decimal';
    case Boolean = 'boolean';
    case Date = 'date';
    case Select = 'select';

    public function getLabel(): string
    {
        return match ($this) {
            self::Text => 'Texto',
            self::Integer => 'Número inteiro',
            self::Decimal => 'Número decimal',
            self::Boolean => 'Sim/Não',
            self::Date => 'Data',
            self::Select => 'Seleção de opções',
        };
    }
}
