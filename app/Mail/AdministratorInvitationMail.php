<?php

namespace App\Mail;

use App\Enums\AdministratorInvitePurpose;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AdministratorInvitationMail extends Mailable
{
    public function __construct(
        public readonly string $tenantName,
        public readonly string $acceptUrl,
        public readonly AdministratorInvitePurpose $purpose,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->purpose === AdministratorInvitePurpose::Provision
            ? 'SEND — convite para assumir a propriedade da empresa'
            : 'SEND — recuperação de acesso administrativo');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.administrator-invitation');
    }
}
