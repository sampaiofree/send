<?php

namespace App\Services\Platform;

use App\Mail\AdministratorInvitationMail;
use App\Mail\EmployeeInvitationMail;
use App\Models\AdministratorInvite;
use App\Models\Tenant;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

final class AdministratorInvitationDelivery
{
    public function configured(): bool
    {
        if (app()->environment('testing') && Mail::isFake()) {
            return true;
        }

        // A log/array transport (including a failover to log) would expose or
        // lose the bearer secret. Require an actual delivery transport.
        $transport = config('mail.mailers.'.config('mail.default').'.transport');
        $https = str_starts_with((string) config('app.url'), 'https://');

        return in_array($transport, ['smtp', 'ses', 'postmark', 'resend', 'mailgun'], true)
            && (app()->environment('local') || $https);
    }

    public function sendEmployee(Tenant $tenant, string $email, #[\SensitiveParameter] string $path): void
    {
        $this->ensureConfigured();
        Mail::to($email)->send(new EmployeeInvitationMail($tenant->getFilamentName(), rtrim(config('app.url'), '/').$path));
    }

    public function ensureConfigured(): void
    {
        if (! $this->configured()) {
            throw ValidationException::withMessages(['recipient_email' => 'Configure um canal de e-mail seguro antes de emitir convites.']);
        }
    }

    public function send(AdministratorInvite $invite, #[\SensitiveParameter] string $token): void
    {
        // Use the configured origin, never the Host header. The fragment is
        // not transmitted in HTTP requests or proxy access logs.
        $link = rtrim((string) config('app.url'), '/').route('administrator-access.show', [], false).'#'.$token;

        Mail::to($invite->recipient_email)->send(new AdministratorInvitationMail($invite->tenant->getFilamentName(), $link, $invite->purpose));
    }
}
