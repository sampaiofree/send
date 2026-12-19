<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ProposalModelType: string implements HasLabel
{
    case Commercial = 'commercial';
    case Technical = 'technical';

    public function getLabel(): string
    {
        return match ($this) {
            self::Commercial => 'Comercial',
            self::Technical => 'Técnico-comercial',
        };
    }
}
