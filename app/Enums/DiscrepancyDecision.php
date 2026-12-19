<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DiscrepancyDecision: string implements HasLabel
{
    case Assess = 'assess';
    case Accept = 'accept';
    case NotPublish = 'not_publish';
    case Reopen = 'reopen';

    public function getLabel(): string
    {
        return match ($this) {
            self::Assess => 'Manter em avaliação',
            self::Accept => 'Aceitar diferença com autorização',
            self::NotPublish => 'Determinar não publicação',
            self::Reopen => 'Reabrir avaliação',
        };
    }
}
