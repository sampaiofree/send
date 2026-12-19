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
            if (! $issuer || ! $this->permissions->hasCurrentGrant($issuer, PermissionKey::CustomersManage)) {
                $this->deny();
            }
            $links = DB::table('customer_portal_users')->where('tenant_id', $tenant->id)->where('customer_id', $customer->id);
            if ((clone $links)->where('status', 'active')->exists()) {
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
                    throw ValidationException::withMessages(['password' => 'Para uma nova conta, escolha uma senha de 12 a 72 caracteres (máximo 72 bytes).']);
                }
                $recipient = User::create(['name' => $invite->recipient_name, 'email' => $invite->recipient_email, 'password' => $password]);
            }
            $now = now();
            $link = (clone $links)->where('user_id', $recipient->id)->lockForUpdate()->first();
            if ($link) {
                (clone $links)->where('id', $link->id)->where('user_id', $recipient->id)->update([
                    'status' => 'active', 'disabled_at' => null, 'activated_at' => $now, 'access_version' => $link->access_version + 1, 'updated_at' => $now,
                ]);
                $linkId = $link->id;
            } else {
                $linkId = DB::table('customer_portal_users')->insertGetId([
                    'tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'user_id' => $recipient->id,
                    'status' => 'active', 'activated_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            DB::table('customer_portal_invites')->where('tenant_id', $tenant->id)->where('customer_id', $customer->id)->where('id', $invite->id)
                ->update(['claimed_at' => $now, 'claimed_portal_link_id' => $linkId, 'updated_at' => $now]);
            $this->audit->portal($recipient, $tenant, $customer->id, $linkId, 'customer_portal_invite.claimed', 'customer_portal_invite', $invite->id);
        }, 3);
    }

    private function deny(): never
    {
        throw ValidationException::withMessages(['invite' => 'Convite indisponível ou dados de acesso incorretos. Confira os dados ou solicite um novo convite.']);
    }
}
