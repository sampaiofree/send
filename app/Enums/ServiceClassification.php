<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ServiceClassification: string implements HasLabel
{
    case Accredited = 'accredited';
    case NonAccredited = 'non_accredited';
    case NotApplicable = 'not_applicable';

    public function getLabel(): string
    {
        return match ($this) {
            self::Accredited => 'Acreditado',
            self::NonAccredited => 'Não acreditado',
            self::NotApplicable => 'Não aplicável',
        };
    }
}
