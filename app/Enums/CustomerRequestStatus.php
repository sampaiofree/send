<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CustomerRequestStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    // Stored by the previous workflow, still used by companies awaiting activation.
    case AwaitingProposal = 'awaiting_proposal';
    case Linked = 'linked';
    case Converted = 'converted';

    public const CASE_STATUSES = [self::Draft, self::Completed, self::Cancelled];

    public const PENDING = [self::AwaitingProposal, self::Draft];

    public function forCase(): self
    {
        return match ($this) {
            self::Draft, self::Cancelled => $this,
            default => self::Completed,
        };
    }

    public static function caseValues(string $status): array
    {
        return array_filter(self::cases(), fn (self $stored) => $stored->forCase()->value === $status);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::Completed => 'Concluída',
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
            self::Completed, self::Converted, self::Linked => 'success',
            self::Cancelled => 'danger',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Completed => 'A solicitação foi concluída. Os ajustes comerciais são feitos na proposta.',
            self::Draft => 'O pedido foi salvo e ainda pode ser editado antes de seguir para o comercial.',
            self::AwaitingProposal => 'O comercial recebeu o pedido e ainda precisa gerar a proposta.',
            self::Converted => 'A proposta já foi criada. Acompanhe o envio e a aprovação em Propostas.',
            self::Cancelled => 'O pedido foi encerrado sem gerar proposta. Veja o motivo na solicitação.',
            self::Linked => 'Status antigo. A proposta já existia quando a solicitação foi aberta para registrar o recebimento dos equipamentos.',
        };
    }
}
