<?php

namespace App\Actions\Portal;

use App\Models\Customer;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class ManageCustomerPortal
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit) {}

    public function issue(User $actor, Customer $record, string $name, string $email): string
    {
        Gate::forUser($actor)->authorize('managePortal', $record);
        $data = Validator::make(['recipient_name' => trim($name), 'recipient_email' => Str::lower(trim($email))], [
            'recipient_name' => ['required', 'string', 'max:255'], 'recipient_email' => ['required', 'email', 'max:255'],
        ])->validate();
        $rateKey = 'portal-invites:issue:'.$this->context->tenantId().':'.$actor->id;
        if (RateLimiter::tooManyAttempts($rateKey, 8)) {
            throw ValidationException::withMessages(['recipient_email' => 'Muitos convites solicitados. Aguarde e tente novamente.']);
        }
        RateLimiter::hit($rateKey, 60);
        $token = bin2hex(random_bytes(32));

        $this->transaction->run(function () use ($actor, $record, $data, $token) {
            $customer = $this->customer($actor, $record);
            if (! $customer->active || $customer->portalUsers()->where('status', 'active')->exists()) {
                throw ValidationException::withMessages(['recipient_email' => 'O cliente deve estar ativo e sem outro acesso ativo ao portal.']);
            }
            $recipient = User::query()->where('email', $data['recipient_email'])->first();
            if ($recipient && ($recipient->disabled_at !== null || $recipient->is_platform_admin)) {
                throw ValidationException::withMessages(['recipient_email' => 'Não foi possível emitir convite para este endereço.']);
            }
            $replaced = $customer->portalInvites()->whereNull('claimed_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $invite = $customer->portalInvites()->create($data + [
                'requested_by_membership_id' => $this->context->membership()->id,
                'recipient_user_id' => $recipient?->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(30),
            ]);
            $this->audit->current($actor, 'customer_portal_invite.issued', 'customer_portal_invite', $invite->id,
                after: ['replaced_pending_invites' => $replaced], customerId: $customer->id);
        });

        return rtrim((string) config('app.url'), '/').route('portal.activation', ['tenant' => $this->context->tenant()->slug], false).'#'.$token;
    }

    public function revokeInvite(User $actor, Customer $record, int $inviteId): void
    {
        $this->transaction->run(function () use ($actor, $record, $inviteId) {
            $customer = $this->customer($actor, $record);
            $invite = $customer->portalInvites()->whereNull('claimed_at')->whereNull('revoked_at')->findOrFail($inviteId);
            $invite->update(['revoked_at' => now()]);
            $this->audit->current($actor, 'customer_portal_invite.revoked', 'customer_portal_invite', $invite->id, customerId: $customer->id);
        });
    }

    public function disable(User $actor, Customer $record, int $linkId, int $version): void
    {
        $this->transaction->run(function () use ($actor, $record, $linkId, $version) {
            $customer = $this->customer($actor, $record);
            $link = $customer->portalUsers()->where('status', 'active')->where('access_version', $version)->findOrFail($linkId);
            $link->update(['status' => 'inactive', 'disabled_at' => now(), 'access_version' => $link->access_version + 1]);
            $customer->portalInvites()->whereNull('claimed_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $this->audit->current($actor, 'customer_portal_user.disabled', 'customer_portal_user', $link->id, ['status' => 'active'], ['status' => 'inactive'], customerId: $customer->id);
        });
    }

    private function customer(User $actor, Customer $record): Customer
    {
        Gate::forUser($actor)->authorize('managePortal', $record);

        return Customer::query()->lockForUpdate()->findOrFail($record->id);
    }
}
