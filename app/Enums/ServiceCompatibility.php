<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ServiceCompatibility: string implements HasLabel
{
    case All = 'all';
    case Specific = 'specific';

    public function guidance(): string
    {
        return match ($this) {
            self::All => 'Aceita qualquer tipo de equipamento, inclusive os que forem cadastrados depois.',
            self::Specific => 'Selecione pelo menos um tipo. Quando houver equipamento, ele deve ser de um dos tipos selecionados.',
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::All => 'Todos os tipos',
            self::Specific => 'Tipos específicos',
        };
    }
}
