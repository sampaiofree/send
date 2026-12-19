<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ExecutionDiscrepancyKind: string implements HasLabel
{
    case Additional = 'additional';
    case Substitution = 'substitution';
    case NotFound = 'not_found';
    case ServiceChange = 'service_change';
    case QuantityChange = 'quantity_change';
    case NotPerformed = 'not_performed';
    case LocationChange = 'location_change';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Additional => 'Adicional',
            self::Substitution => 'Substituição de equipamento',
            self::NotFound => 'Equipamento não localizado',
            self::ServiceChange => 'Serviço alterado',
            self::QuantityChange => 'Quantidade acima do previsto',
            self::NotPerformed => 'Serviço não realizado ou interrompido',
            self::LocationChange => 'Local de execução diferente',
            self::Other => 'Outra diferença',
        };
    }
}
