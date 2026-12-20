<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CustomerRequestStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case AwaitingProposal = 'awaiting_proposal';
    case Linked = 'linked';
    case Converted = 'converted';
    case Cancelled = 'cancelled';

    public const PENDING = [self::AwaitingProposal, self::Draft];

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::AwaitingProposal => 'Aguardando proposta',
            self::Linked => 'Vinculada à proposta',
            self::Converted => 'Convertida em proposta',
            self::Cancelled => 'Cancelada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::AwaitingProposal => 'warning',
            self::Converted, self::Linked => 'success',
            self::Cancelled => 'danger',
        };
    }
}
