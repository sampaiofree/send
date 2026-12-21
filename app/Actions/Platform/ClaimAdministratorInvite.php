<?php

namespace App\Actions\Platform;

use App\Enums\AdministratorInvitePurpose;
use App\Enums\MembershipStatus;
use App\Enums\PermissionKey;
use App\Enums\TenantStatus;
use App\Models\AdministratorInvite;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TenantRoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ClaimAdministratorInvite
{
    public function __construct(
        private TenantContext $context,
        private ActivityRecorder $audit,
        private AuthorizationTransaction $transaction,
    ) {}

    public function execute(#[\SensitiveParameter] string $token, string $email, #[\SensitiveParameter] string $password): void
    {
        if (! preg_match('/^[a-f0-9]{64}$/D', $token) || strlen($password) > 72) {
            $this->deny();
        }

        $hash = hash('sha256', $token);
        $reference = AdministratorInvite::query()->where('token_hash', $hash)->first();
        if (! $reference) {
            $this->deny();
        }

        $rateKey = 'administrator-invites:claim:'.$reference->id;
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $this->deny();
        }
        RateLimiter::hit($rateKey, 600);

        DB::transaction(function () use ($reference, $hash, $email, $password) {
            // Consistent lock order: tenant, then invite, then identity.
            $tenant = Tenant::query()->whereKey($reference->tenant_id)->lockForUpdate()->firstOrFail();
            $invite = AdministratorInvite::query()->where('tenant_id', $tenant->id)->whereKey($reference->id)->lockForUpdate()->firstOrFail();

            if ($tenant->status !== TenantStatus::Active || ! hash_equals($invite->token_hash, $hash)
                || $invite->claimed_at !== null || $invite->revoked_at !== null || $invite->expires_at->lessThanOrEqualTo(now())
                || $invite->recipient_email !== Str::lower(trim($email))
                || ! User::query()->whereKey($invite->requested_by_user_id)->where('is_platform_admin', true)->whereNull('disabled_at')->exists()) {
                $this->deny();
            }

            if ($invite->purpose === AdministratorInvitePurpose::Provision && ($tenant->owner_membership_id !== null || $tenant->memberships()->exists())) {
                $this->deny();
            }

            $recipient = User::query()->where('email', $invite->recipient_email)->lockForUpdate()->first();
            if ($invite->recipient_user_id !== null && $recipient?->id !== $invite->recipient_user_id) {
                $this->deny();
            }

            if ($recipient) {
                if ($recipient->is_platform_admin || $recipient->disabled_at !== null || ! Hash::check($password, $recipient->password)) {
                    $this->deny();
                }
            } else {
                if (mb_strlen($password) < 12 || strlen($password) > 72) {
                    throw ValidationException::withMessages(['password' => 'Para uma nova conta, use uma senha de 12 a 72 caracteres (máximo 72 bytes).']);
                }

                $recipient = User::create(['name' => $invite->recipient_name, 'email' => $invite->recipient_email, 'password' => $password]);
                $recipient->email_verified_at = now();
                $recipient->save();
            }

            $membership = TenantMembership::query()->where('tenant_id', $tenant->id)->where('user_id', $recipient->id)->first();
            if (! $membership) {
                $membership = new TenantMembership(['joined_at' => now()]);
                $membership->tenant()->associate($tenant);
                $membership->user()->associate($recipient);
                $membership->save();
            } elseif ($invite->purpose === AdministratorInvitePurpose::Recovery) {
                $membership->update(['status' => MembershipStatus::Active, 'disabled_at' => null]);
            }

            $invite->claimed_membership_id = $membership->id;
            $invite->claimed_at = now();
            $invite->save();

            if ($invite->purpose === AdministratorInvitePurpose::Provision) {
                app(DefineTenantOwner::class)->provision($tenant, $membership);
            }

            // The verified recipient, never the SaaS operator, temporarily
            // establishes their own authorized context for role provisioning.
            $this->context->activate($recipient, $tenant);
            try {
                app(PermissionSeeder::class)->run();
                $role = null;
                if ($invite->purpose === AdministratorInvitePurpose::Provision) {
                    app(TenantRoleSeeder::class)->run($this->transaction);
                } elseif ($tenant->owner_membership_id !== $membership->id) {
                    $role = $this->recoveryRole($invite);
                    TenantUserRole::query()->firstOrCreate(['tenant_user_id' => $membership->id, 'role_id' => $role->id]);
                }

                $this->audit->internal($recipient, $tenant, $membership, 'administrator_invite.claimed', 'administrator_invite', $invite->id,
                    context: ['purpose' => $invite->purpose->value, 'requested_by_user_id' => $invite->requested_by_user_id, 'role_id' => $role?->id]);
            } finally {
                $this->context->clear();
            }
        }, 3);

        RateLimiter::clear($rateKey);
    }

    private function recoveryRole(AdministratorInvite $invite): Role
    {
        $catalog = Permission::query()->whereIn('key', array_column(PermissionKey::cases(), 'value'))->pluck('id')->all();
        foreach (Role::where('active', true)->with('permissionAssignments')->get() as $existing) {
            $ids = $existing->permissionAssignments->pluck('permission_id')->all();
            if (count($catalog) === count($ids) && ! array_diff($catalog, $ids)) {
                return $existing;
            }
        }

        // Preserve configured roles, including intentionally revoked grants.
        // Recovery establishes a new explicitly authorized role instead.
        $role = Role::query()->create(['name' => 'Administrador empresarial — convite '.$invite->id]);
        foreach ($catalog as $id) {
            RolePermission::query()->create(['role_id' => $role->id, 'permission_id' => $id]);
        }

        return $role;
    }

    private function deny(): never
    {
        throw ValidationException::withMessages(['invite' => 'Convite inválido, expirado ou indisponível. Confirme os dados ou solicite um novo convite.']);
    }
}
