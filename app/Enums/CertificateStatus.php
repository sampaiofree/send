<?php

namespace App\Enums;

enum CertificateStatus: string
{
    case Draft = 'draft';
    case AwaitingApproval = 'awaiting_approval';
    case Returned = 'returned';
    case Approved = 'approved';
    case Published = 'published';

    public function label(bool $checked = false): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::AwaitingApproval => $checked ? 'Para aprovar' : 'Para conferir',
            self::Returned => 'Devolvido',
            self::Approved => 'Aprovado',
            self::Published => 'Publicado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::AwaitingApproval => 'info',
            self::Returned => 'warning',
            self::Approved, self::Published => 'success',
        };
    }
}
