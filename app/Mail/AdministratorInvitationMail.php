<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AdministratorInvitationMail extends Mailable
{
    public function __construct(
        public readonly string $tenantName,
        public readonly string $acceptUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'SEND — convite de acesso administrativo');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.administrator-invitation');
    }
}
