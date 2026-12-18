<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DocumentType: string implements HasLabel
{
    case Proposal = 'proposal';
    case WorkOrder = 'work_order';
    case Certificate = 'certificate';
    case Report = 'report';

    public function getLabel(): string
    {
        return match ($this) {
            self::Proposal => 'Proposta',
            self::WorkOrder => 'Ordem de serviço',
            self::Certificate => 'Certificado',
            self::Report => 'Laudo',
        };
    }
}
