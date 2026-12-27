<?php

namespace App\Actions\Portal;

use App\Enums\PermissionKey;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\PermissionResolver;
use App\Services\Portal\PortalAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

final readonly class ClaimCustomerPortalInvite
{
    public function __construct(private PermissionResolver $permissions, private ActivityRecorder $audit) {}

    public function execute(Tenant $tenant, #[\SensitiveParameter] string $token, string $email, #[\SensitiveParameter] string $password): void
    {
        if (! PortalAccess::available($tenant) || ! preg_match('/^[a-f0-9]{64}$/D', $token) || strlen($password) > 72) {
            $this->deny();
        }
        $hash = hash('sha256', $token);
        // Bearer-token lookup is an identity boundary. No internal tenant membership is created.
        $reference = DB::table('customer_portal_invites')->where('tenant_id', $tenant->id)->where('token_hash', $hash)->first(['id', 'customer_id']);
        if (! $reference) {
            $this->deny();
        }
        $rateKey = 'portal-invites:claim:'.$reference->id;
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $this->deny();
        }
        RateLimiter::hit($rateKey, 600);

        DB::transaction(function () use ($tenant, $reference, $hash, $email, $password) {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $customer = DB::table('customers')->where('tenant_id', $tenant->id)->where('id', $reference->customer_id)->lockForUpdate()->first(['id', 'active']);
            $invite = DB::table('customer_portal_invites')->where('tenant_id', $tenant->id)->where('customer_id', $reference->customer_id)->where('id', $reference->id)->lockForUpdate()->first();
            if (! PortalAccess::available($tenant) || ! $customer?->active || ! $invite || ! hash_equals($invite->token_hash, $hash)
                || $invite->claimed_at !== null || $invite->revoked_at !== null || Carbon::parse($invite->expires_at)->lessThanOrEqualTo(now())
                || $invite->recipient_email !== Str::lower(trim($email))) {
                $this->deny();
            }
            $issuer = TenantMembership::query()->where('tenant_id', $tenant->id)->whereKey($invite->requested_by_membership_id)->first();
            $contacts = DB::table('customer_contacts')->where('tenant_id', $tenant->id)->where('customer_id', $customer->id)->whereRaw('LOWER(TRIM(email)) = ?', [$invite->recipient_email])->lockForUpdate()->get();
            $contact = $contacts->first();
            if ($contacts->count() !== 1 || ! $contact->active || $contact->portal_revoked_at || $contact->id !== $invite->customer_contact_id
                || ! $issuer || ! $this->authorizedIssuer($issuer, $invite, $contact)) {
                $this->deny();
            }
            $links = DB::table('customer_portal_users')->where('tenant_id', $tenant->id)->where('customer_id', $customer->id);
            if ((clone $links)->where('customer_contact_id', $contact->id)->where('status', 'active')->exists()) {
                $this->deny();
            }
            $recipient = User::query()->where('email', $invite->recipient_email)->lockForUpdate()->first();
            if ($invite->recipient_user_id !== null && $recipient?->id !== $invite->recipient_user_id) {
                $this->deny();
            }
            if ($recipient) {
                if ($recipient->disabled_at !== null || $recipient->is_platform_admin || ! Hash::check($password, $recipient->password)) {
                    $this->deny();
                }
            } else {
                if (mb_strlen($password) < 12) {
                    throw ValidationException::withMessages(['password' => 'Escolha uma senha com pelo menos 12 caracteres.']);
                }
                $recipient = User::create(['name' => $invite->recipient_name, 'email' => $invite->recipient_email, 'password' => $password]);
            }
            $now = now();
            $link = (clone $links)->where('user_id', $recipient->id)->lockForUpdate()->first();
            if ($link && ($link->status === 'active' || ($link->customer_contact_id && $link->customer_contact_id !== $contact->id))) {
                $this->deny();
            }
            if ($link) {
                (clone $links)->where('id', $link->id)->where('user_id', $recipient->id)->update([
                    'customer_contact_id' => $contact->id, 'status' => 'active', 'disabled_at' => null, 'activated_at' => $now, 'access_version' => $link->access_version + 1, 'updated_at' => $now,
                ]);
                $linkId = $link->id;
            } else {
                $linkId = DB::table('customer_portal_users')->insertGetId([
                    'tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'user_id' => $recipient->id,
                    'customer_contact_id' => $contact->id, 'status' => 'active', 'activated_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            DB::table('customer_portal_invites')->where('tenant_id', $tenant->id)->where('customer_id', $customer->id)->where('id', $invite->id)
                ->update(['claimed_at' => $now, 'claimed_portal_link_id' => $linkId, 'updated_at' => $now]);
            $this->audit->portal($recipient, $tenant, $customer->id, $linkId, 'customer_portal_invite.claimed', 'customer_portal_invite', $invite->id);
        }, 3);
    }

    private function authorizedIssuer(TenantMembership $issuer, stdClass $invite, stdClass $contact): bool
    {
        if ($this->permissions->hasCurrentGrant($issuer, PermissionKey::CustomersManage)) {
            return true;
        }
        if ($contact->portal_full_access) {
            return false;
        }
        if ($this->permissions->hasCurrentGrant($issuer, PermissionKey::CertificatesPublish)) {
            return true;
        }
        if (! $invite->archive_delivery_id || ! $this->permissions->hasCurrentGrant($issuer, PermissionKey::CertificatesImportExisting)) {
            return false;
        }

        // A public activation has no internal tenant context. Match the exact delivery
        // recorded by the worker, never another invitation or an unrelated grant.
        $recipient = ['tenant_id' => $issuer->tenant_id, 'customer_id' => $invite->customer_id, 'customer_contact_id' => $contact->id];
        $delivery = DB::table('portal_certificate_deliveries')->where($recipient)
            ->where('requested_by', $issuer->user_id)->where('initial_import', true)->where('channel', 'email')
            ->whereIn('status', ['processing', 'accepted', 'unknown'])->where('contact_version', $contact->portal_version)
            ->find($invite->archive_delivery_id);
        if (! $delivery) {
            return false;
        }
        $key = ['tenant_id' => $issuer->tenant_id, 'customer_id' => $invite->customer_id, 'certificate_id' => $delivery->certificate_id];

        return DB::table('certificates')->where('tenant_id', $issuer->tenant_id)->where('customer_id', $invite->customer_id)
            ->where('id', $delivery->certificate_id)->where('origin', 'archive')->where('document_kind', 'certificate')
            ->where('current_published_revision_id', $delivery->certificate_revision_id)->exists()
            && DB::table('certificate_revisions')->where($key)->where('id', $delivery->certificate_revision_id)
                ->where('created_by_membership_id', $issuer->id)->where('origin', 'archive')->where('status', 'published')->exists()
            && DB::table('portal_certificate_policies')->where($key)->where('version', $delivery->policy_version)->where('available', true)->exists()
            && DB::table('portal_certificate_grants')->where($key)->where('customer_contact_id', $contact->id)->whereNull('revoked_at')->exists();
    }

    private function deny(): never
    {
        throw ValidationException::withMessages(['invite' => 'Convite indisponível ou dados de acesso incorretos. Confira os dados ou solicite um novo convite.']);
    }
}
