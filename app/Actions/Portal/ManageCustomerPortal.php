<?php

namespace App\Actions\Portal;

use App\Models\Certificate;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Integrations\TenantMailer;
use App\Services\Integrations\UnconfirmedSmtpDelivery;
use App\Services\Portal\PortalAccess;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final readonly class ManageCustomerPortal
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit) {}

    public function issue(User $actor, Customer $record, CustomerContact $contact): string
    {
        Gate::forUser($actor)->authorize('managePortal', $record);
        $key = 'portal-invites:issue:'.$this->context->tenantId().':'.$actor->id;
        if (RateLimiter::tooManyAttempts($key, 8)) {
            $this->deny('Muitos convites solicitados. Aguarde um minuto.');
        }
        RateLimiter::hit($key, 60);

        return $this->generate($actor, $record, $contact, false);
    }

    public function send(User $actor, Customer $record, CustomerContact $contact): void
    {
        $url = $this->issue($actor, $record, $contact);
        $email = mb_strtolower(trim($contact->email));
        $company = $this->context->tenant();
        $hash = hash('sha256', parse_url($url, PHP_URL_FRAGMENT));
        if (! $record->portalInvites()->where('customer_contact_id', $contact->id)->where('token_hash', $hash)
            ->where('recipient_email', $email)->whereNull('claimed_at')->whereNull('revoked_at')->exists()) {
            $this->deny('O convite mudou. Atualize os dados do contato antes de reenviar.');
        }
        try {
            app(TenantMailer::class)->send($company, $email, 'Ativar meu acesso ao portal', 'portal.invitation', compact('company', 'record', 'email', 'url'));
        } catch (UnconfirmedSmtpDelivery $error) {
            // The server may have accepted DATA. Preserve the one-use link until expiry or a new invitation.
            Log::warning('portal.invitation_unconfirmed', ['tenant_id' => $company->id, 'contact_id' => $contact->id]);
            throw $error;
        } catch (\Throwable) {
            $record->portalInvites()->where('token_hash', $hash)
                ->whereNull('claimed_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
            Log::warning('portal.invitation_failed', ['tenant_id' => $company->id, 'contact_id' => $contact->id]);
            $this->deny('Confira o SMTP da empresa e reenvie o convite para gerar um novo link.');
        }
        $this->audit->current($actor, 'customer_portal_invite.sent', 'customer_contact', $contact->id, customerId: $record->id);
    }

    public function issueForDelivery(User $actor, Customer $record, CustomerContact $contact, int $deliveryId): string
    {
        return $this->transaction->run(function () use ($actor, $record, $contact, $deliveryId) {
            $request = DB::table('portal_certificate_deliveries')->where('tenant_id', $this->context->tenantId())
                ->where('customer_id', $record->id)->where('customer_contact_id', $contact->id)
                ->where('requested_by', $actor->id)->where('channel', 'email')->where('status', 'pending')->lockForUpdate()->find($deliveryId);
            abort_unless($request && $request->contact_version === $contact->portal_version, 403);
            $certificate = Certificate::query()->where('current_published_revision_id', $request->certificate_revision_id)->findOrFail($request->certificate_id);
            app(CertificateAccess::class)->deliveryRecipient($actor, $certificate, $request);

            return $this->generate($actor, $record, $contact, true, $request->initial_import ? $request->id : null);
        });
    }

    private function generate(User $actor, Customer $record, CustomerContact $contact, bool $delivery, ?int $archiveDeliveryId = null): string
    {
        return $this->transaction->run(function () use ($actor, $record, $contact, $delivery, $archiveDeliveryId) {
            $customer = Customer::query()->lockForUpdate()->findOrFail($record->id);
            $current = $customer->contacts()->lockForUpdate()->findOrFail($contact->id);
            if (! $delivery || $current->portal_full_access) {
                Gate::forUser($actor)->authorize('managePortal', $customer);
            }
            abort_unless(PortalAccess::available($this->context->tenant()), 403);
            $email = mb_strtolower(trim((string) $current->email));
            if (! $customer->active || ! $current->active || $current->portal_revoked_at
                || $current->portal_version !== ($contact->portal_version ?? 1)
                || $email !== mb_strtolower(trim((string) $contact->email)) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->deny('Confira a situação e o e-mail do contato.');
            }
            if ($customer->contacts()->whereRaw('LOWER(TRIM(email)) = ?', [$email])->count() !== 1) {
                $this->deny('E-mail duplicado. Cadastre um endereço individual para cada contato.');
            }
            $recipient = User::where('email', $email)->first();
            if ($recipient && $customer->portalUsers()->where('user_id', $recipient->id)->where('customer_contact_id', '<>', $current->id)->exists()) {
                $this->deny('Este e-mail já pertence a outro vínculo do cliente. Use um endereço individual.');
            }
            if (($recipient && ($recipient->disabled_at || $recipient->is_platform_admin)) || $customer->portalUsers()->where('status', 'active')->where('customer_contact_id', $current->id)->exists()) {
                $this->deny('Conta indisponível ou já vinculada.');
            }
            $token = bin2hex(random_bytes(32));
            $replaced = $this->cancel($customer, $current);
            $invite = $customer->portalInvites()->make([
                'customer_contact_id' => $current->id, 'recipient_name' => $current->name, 'recipient_email' => $email,
                'requested_by_membership_id' => $this->context->membership()->id, 'recipient_user_id' => $recipient?->id,
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(30),
            ]);
            if ($archiveDeliveryId && ! $current->portal_full_access) {
                $invite->archive_delivery_id = $archiveDeliveryId;
            }
            $invite->saveOrFail();
            $this->audit->current($actor, 'customer_portal_invite.issued', 'customer_portal_invite', $invite->id, after: ['replaced_pending_invites' => $replaced], customerId: $customer->id);

            return rtrim((string) config('app.url'), '/').route('portal.activation', ['tenant' => $this->context->tenant()->slug], false).'#'.$token;
        });
    }

    public function revokeInvite(User $actor, Customer $record, int $inviteId): void
    {
        $this->transaction->run(function () use ($actor, $record, $inviteId) {
            $customer = $this->customer($actor, $record);
            $invite = $customer->portalInvites()->whereNull('claimed_at')->whereNull('revoked_at')->findOrFail($inviteId);
            $invite->update(['revoked_at' => now()]);
            // Explicit cancellation also invalidates deliveries queued before it.
            $customer->contacts()->whereKey($invite->customer_contact_id)->increment('portal_version');
            $this->audit->current($actor, 'customer_portal_invite.revoked', 'customer_portal_invite', $invite->id, customerId: $customer->id);
        });
    }

    public function scope(User $actor, Customer $record, CustomerContact $contact, bool $full, int $version): void
    {
        $this->transaction->run(function () use ($actor, $record, $contact, $full, $version) {
            $customer = $this->customer($actor, $record);
            $current = $customer->contacts()->where('active', true)->where('portal_version', $version)->lockForUpdate()->findOrFail($contact->id);
            if ($full && ($current->portal_revoked_at || ! filter_var(trim((string) $current->email), FILTER_VALIDATE_EMAIL) || $customer->contacts()->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($current->email))])->count() !== 1)) {
                $this->deny('Reative o contato e confira se o e-mail é válido e individual.');
            }
            $before = $current->only(['portal_full_access', 'portal_version']);
            $current->forceFill(['portal_revoked_at' => null, 'portal_full_access' => $full, 'portal_version' => $version + 1])->save();
            $this->audit->current($actor, 'customer_portal.scope_changed', 'customer_contact', $current->id, $before, $current->only(['portal_full_access', 'portal_version']), customerId: $customer->id);
        });
    }

    public function disable(User $actor, Customer $record, int $linkId, int $version): void
    {
        $this->transaction->run(function () use ($actor, $record, $linkId, $version) {
            $customer = $this->customer($actor, $record);
            $link = $customer->portalUsers()->where('status', 'active')->where('access_version', $version)->findOrFail($linkId);
            $this->invalidate($actor, $customer, $customer->contacts()->findOrFail($link->customer_contact_id));
        });
    }

    public function blockContact(User $actor, Customer $record, CustomerContact $contact, int $version): void
    {
        $this->transaction->run(function () use ($actor, $record, $contact, $version) {
            $customer = $this->customer($actor, $record);
            $current = $customer->contacts()->where('active', true)->whereNull('portal_revoked_at')
                ->where('portal_version', $version)->lockForUpdate()->findOrFail($contact->id);
            $this->invalidate($actor, $customer, $current, manual: true);
        });
    }

    /** Called before saving the edited contact, under the same tenant and contact locks. */
    public function emailChanged(User $actor, Customer $customer, CustomerContact $contact): void
    {
        Gate::forUser($actor)->authorize('update', $customer);
        abort_unless(DB::transactionLevel() > 0 && $contact->customer_id === $customer->id && $contact->tenant_id === $customer->tenant_id, 403);
        $cancelled = $this->cancel($customer, $contact);
        $disabled = $this->disconnect($customer, $contact);
        $contact->portal_version++;
        $this->audit->current($actor, 'customer_portal.email_changed', 'customer_contact', $contact->id,
            after: ['cancelled' => $cancelled, 'disabled' => $disabled, 'portal_version' => $contact->portal_version], customerId: $customer->id);
    }

    public function invalidate(User $actor, Customer $customer, CustomerContact $contact, bool $manual = false): void
    {
        Gate::forUser($actor)->authorize('update', $customer);
        abort_unless($contact->customer_id === $customer->id && $contact->tenant_id === $customer->tenant_id, 403);
        $cancelled = $this->cancel($customer, $contact);
        $disabled = $this->disconnect($customer, $contact);
        $revoked = DB::table('portal_certificate_grants')->where('tenant_id', $customer->tenant_id)->where('customer_id', $customer->id)->where('customer_contact_id', $contact->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_by' => $actor->id, 'updated_at' => now()]);
        if (! $manual && ! $cancelled && ! $disabled && ! $revoked && ! $contact->portal_full_access) {
            $contact->portal_version++;

            return;
        }
        $contact->forceFill(['portal_revoked_at' => now(), 'portal_full_access' => false, 'portal_version' => $contact->portal_version + 1])->save();
        $this->audit->current($actor, 'customer_portal_user.disabled', 'customer_contact', $contact->id, after: compact('cancelled', 'disabled', 'revoked'), customerId: $customer->id);
    }

    private function disconnect(Customer $customer, CustomerContact $contact): int
    {
        return $customer->portalUsers()->where('customer_contact_id', $contact->id)->where('status', 'active')
            ->update(['status' => 'inactive', 'disabled_at' => now(), 'access_version' => DB::raw('access_version + 1')]);
    }

    private function cancel(Customer $customer, CustomerContact $contact): int
    {
        return $customer->portalInvites()->where('customer_contact_id', $contact->id)->whereNull('claimed_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    private function customer(User $actor, Customer $record): Customer
    {
        Gate::forUser($actor)->authorize('managePortal', $record);

        return Customer::query()->lockForUpdate()->findOrFail($record->id);
    }

    private function deny(string $message): never
    {
        throw ValidationException::withMessages(['recipient_email' => $message]);
    }
}
