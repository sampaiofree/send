<?php

namespace App\Enums;

enum DeliveryStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Accepted = 'smtp_accepted';
    case Processed = 'chait_processed';
    case Attention = 'attention';
    case Unknown = 'unknown';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',self::Processing => 'Em processamento',self::Accepted => 'Aceito pelo SMTP',self::Processed => 'Processado pelo Chait',
            self::Attention => 'Requer atenção',self::Unknown => 'Sem confirmação',self::Failed => 'Falhou',self::Cancelled => 'Cancelado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Accepted,self::Processed => 'success',self::Attention,self::Unknown => 'warning',self::Failed => 'danger',
            self::Pending,self::Processing => 'info',self::Cancelled => 'gray',
        };
    }
}
