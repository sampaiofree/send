<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ServiceExecutionMode: string implements HasLabel
{
    case Field = 'field';
    case Laboratory = 'laboratory';
    case Both = 'both';

    public function getLabel(): string
    {
        return match ($this) {
            self::Field => 'Campo',
            self::Laboratory => 'Laboratório',
            self::Both => 'Campo e laboratório',
        };
    }
}
