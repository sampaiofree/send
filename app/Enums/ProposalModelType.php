<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ProposalModelType: string implements HasLabel
{
    case Commercial = 'commercial';
    case Technical = 'technical';

    public static function forResponsibilities(?string $supplier, ?string $customer): self
    {
        return filled($supplier) || filled($customer) ? self::Technical : self::Commercial;
    }

    public function pdfTitle(): string
    {
        return 'Proposta '.mb_strtolower($this->getLabel());
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Commercial => 'Comercial',
            self::Technical => 'Técnico-comercial',
        };
    }
}
