<?php

namespace App\Enums;

enum IntegrationChannel: string
{
    case Smtp = 'smtp';
    case Chait = 'chait';

    public function label(): string
    {
        return $this === self::Smtp ? 'E-mail · SMTP' : 'WhatsApp · Chait';
    }

    public function secret(): string
    {
        return $this === self::Smtp ? 'password' : 'webhook_url';
    }
}
