<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ServiceExecutionMode: string implements HasLabel
{
    case Field = 'field';
    case Laboratory = 'laboratory';
    case Both = 'both';

    public const SINGLE_OPTIONS = [
        self::Laboratory->value => 'Laboratório',
        self::Field->value => 'Externo',
    ];

    public function getLabel(): string
    {
        return $this === self::Both ? 'Externo e laboratório' : self::SINGLE_OPTIONS[$this->value];
    }
}
