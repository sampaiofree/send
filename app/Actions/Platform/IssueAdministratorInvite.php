<?php

namespace App\Actions\Platform;

use App\Enums\AdministratorInvitePurpose;
use App\Enums\TenantStatus;
use App\Models\AdministratorInvite;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Platform\AdministratorInvitationDelivery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class IssueAdministratorInvite
{
    public function __construct(
        private ActivityRecorder $audit,
        private AdministratorInvitationDelivery $delivery,
    ) {}

    public function execute(User $actor, Tenant $tenant, AdministratorInvitePurpose $purpose, string $name, string $email, string $reason, #[\SensitiveParameter] string $currentPassword): AdministratorInvite
    {
        Gate::forUser($actor)->authorize('inviteAdministrator', $tenant);
        $this->delivery->ensureConfigured();

        $data = Validator::make([
            'recipient_name' => trim($name), 'recipient_email' => Str::lower(trim($email)), 'reason' => trim($reason),
        ], [
            'recipient_name' => ['required', 'string', 'max:255'],
            'recipient_email' => ['required', 'email', 'max:255'],
            'reason' => ['required', 'string', 'max:500'],
        ])->validate();

        $rateKey = 'administrator-invites:issue:'.$actor->id;
        if (RateLimiter::tooManyAttempts($rateKey, 8)) {
            throw ValidationException::withMessages(['current_password' => 'Muitas tentativas. Aguarde antes de tentar novamente.']);
        }
        RateLimiter::hit($rateKey, 60);

        $token = bin2hex(random_bytes(32));

        $invite = DB::transaction(function () use ($actor, $tenant, $purpose, $data, $currentPassword, $token) {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('inviteAdministrator', $tenant);

            $issuer = User::query()->whereKey($actor->id)->whereNull('disabled_at')->where('is_platform_admin', true)->firstOrFail();
            if (strlen($currentPassword) > 72 || ! Hash::check($currentPassword, $issuer->password)) {
                throw ValidationException::withMessages(['current_password' => 'Confirme a senha da sua conta administrativa.']);
            }

            $hasMemberships = $tenant->memberships()->exists();
            $pendingOwner = $tenant->owner_membership_id && $tenant->memberships()->whereKey($tenant->owner_membership_id)
                ->whereHas('user', fn ($query) => $query->whereNotNull('initial_password_hash'))->exists();
            if ($tenant->status !== TenantStatus::Active || ($purpose === AdministratorInvitePurpose::Provision && ($hasMemberships || $tenant->owner_membership_id !== null))
                || ($purpose === AdministratorInvitePurpose::Recovery && (! $hasMemberships || $pendingOwner))) {
                throw ValidationException::withMessages(['recipient_email' => 'O estado atual da empresa não permite este tipo de convite.']);
            }

            $recipient = User::query()->where('email', $data['recipient_email'])->first();
            if ($recipient && ($recipient->is_platform_admin || $recipient->disabled_at !== null)) {
                throw ValidationException::withMessages(['recipient_email' => 'Esta identidade não pode receber o convite empresarial.']);
            }

            $revoked = AdministratorInvite::query()->where('tenant_id', $tenant->id)
                ->whereNull('claimed_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);

            $invite = new AdministratorInvite($data + ['purpose' => $purpose, 'expires_at' => now()->addMinutes(30)]);
            $invite->tenant_id = $tenant->id;
            $invite->requested_by_user_id = $issuer->id;
            $invite->recipient_user_id = $recipient?->id;
            $invite->token_hash = hash('sha256', $token);
            $invite->save();

            $this->audit->platform($issuer, $tenant, 'administrator_invite.issued', 'administrator_invite', $invite->id,
                context: ['purpose' => $purpose->value, 'reason' => $invite->reason, 'replaced_pending_invites' => $revoked]);

            return $invite;
        });

        try {
            $this->delivery->send($invite, $token);
        } catch (Throwable) {
            // Never include exception dumps, recipient credentials, or the URL in audit.
            DB::transaction(function () use ($actor, $invite) {
                $tenant = Tenant::query()->whereKey($invite->tenant_id)->lockForUpdate()->firstOrFail();
                AdministratorInvite::query()->where('tenant_id', $tenant->id)->whereKey($invite->id)
                    ->whereNull('claimed_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
                $this->audit->platform($actor, $tenant, 'administrator_invite.delivery_failed', 'administrator_invite', $invite->id);
            });

            throw ValidationException::withMessages(['recipient_email' => 'Não foi possível entregar o convite. Ele foi invalidado; emita um novo após corrigir a entrega.']);
        }

        return $invite;
    }
}
