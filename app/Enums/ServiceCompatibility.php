<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ServiceCompatibility: string implements HasLabel
{
    case NotApplicable = 'none';
    case All = 'all';
    case Specific = 'specific';

    public function guidance(): string
    {
        return match ($this) {
            self::NotApplicable => 'Use para serviços sem equipamento, como consultoria ou treinamento.',
            self::All => 'Aceita qualquer tipo de equipamento. Na proposta, basta informar o tipo e a quantidade. Identifique cada equipamento na execução.',
            self::Specific => 'Selecione os tipos atendidos. Na proposta, basta informar o tipo e a quantidade. Identifique cada equipamento na execução.',
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::NotApplicable => 'Não se aplica',
            self::All => 'Todos os tipos',
            self::Specific => 'Tipos específicos',
        };
    }
}
