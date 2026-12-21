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

    public function getDescription(): string
    {
        return match ($this) {
            self::Draft => 'O pedido foi salvo e ainda pode ser editado antes de seguir para o comercial.',
            self::AwaitingProposal => 'O comercial recebeu o pedido e ainda precisa gerar a proposta.',
            self::Converted => 'A proposta já foi criada. Acompanhe o envio e a aprovação em Propostas.',
            self::Cancelled => 'O pedido foi encerrado sem gerar proposta. Veja o motivo na solicitação.',
            self::Linked => 'Status antigo. A proposta já existia quando a solicitação foi aberta para registrar o recebimento dos equipamentos.',
        };
    }
}
