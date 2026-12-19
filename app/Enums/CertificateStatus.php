<?php

namespace App\Enums;

enum CertificateStatus: string
{
    case Draft = 'draft';
    case AwaitingApproval = 'awaiting_approval';
    case Returned = 'returned';
    case Approved = 'approved';
    case Published = 'published';
    case Superseded = 'superseded';
    case Cancelled = 'cancelled';

    public function label(bool $checked = false): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::AwaitingApproval => $checked ? 'Para aprovar' : 'Para conferir',
            self::Returned => 'Devolvido',
            self::Approved => 'Aprovado',
            self::Published => 'Publicado',
            self::Superseded => 'Substituído',
            self::Cancelled => 'Cancelado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft, self::Superseded => 'gray',
            self::AwaitingApproval => 'info',
            self::Returned => 'warning',
            self::Cancelled => 'danger',
            self::Approved, self::Published => 'success',
        };
    }
}
