<?php

namespace App\Actions\Authorization;

use App\Enums\MembershipStatus;
use App\Enums\PermissionKey;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Authorization\PermissionResolver;
use App\Services\Platform\AdministratorInvitationDelivery;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class ManageEmployeeAccess
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private PermissionResolver $permissions, private ActivityRecorder $audit) {}

    public static function available(Tenant $tenant): bool
    {
        return $tenant->status === TenantStatus::Active && (self::demo($tenant) || app(AdministratorInvitationDelivery::class)->configured());
    }

    public static function demo(Tenant $tenant): bool
    {
        return app()->environment(['local', 'testing']) && config('ui.preview_enabled') && str_starts_with($tenant->slug, 'ui-preview-') && $tenant->status === TenantStatus::Active;
    }

    public function issue(User $actor, string $name, string $email): ?string
    {
        [$tenant, $id, $address, $token] = $this->transaction->run(function () use ($actor, $name, $email) {
            Gate::forUser($actor)->authorize(PermissionKey::UsersManage->value);
            $tenant = $this->context->tenant();
            abort_unless(self::available($tenant), 403);
            $data = Validator::make(['recipient_name' => trim($name), 'recipient_email' => Str::lower(trim($email))], ['recipient_name' => 'required|string|max:255', 'recipient_email' => 'required|email|max:255'])->validate();
            $recipient = User::query()->where('email', $data['recipient_email'])->first();
            if ($recipient && ($recipient->is_platform_admin || $recipient->disabled_at || $recipient->memberships()->where('tenant_id', $tenant->id)->exists())) {
                throw ValidationException::withMessages(['recipient_email' => 'Este usuário já possui vínculo ou não pode receber convite.']);
            }
            DB::table('employee_invites')->where('tenant_id', $tenant->id)->where('recipient_email', $data['recipient_email'])->whereNull('claimed_at')->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            $token = bin2hex(random_bytes(32));
            $id = DB::table('employee_invites')->insertGetId($data + ['tenant_id' => $tenant->id, 'requested_by_membership_id' => $this->context->membership()->id, 'recipient_user_id' => $recipient?->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(30), 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->current($actor, 'employee_invite.issued', 'employee_invite', $id);

            return [$tenant, $id, $data['recipient_email'], $token];
        });

        $path = route('employee.activation', ['tenant' => $tenant->slug], false).'#'.$token;
        if (self::demo($tenant)) {
            return url($path);
        }

        try {
            app(AdministratorInvitationDelivery::class)->sendEmployee($tenant, $address, $path);
        } catch (\Throwable) {
            DB::transaction(function () use ($tenant, $id, $actor) {
                DB::table('employee_invites')->where('tenant_id', $tenant->id)->where('id', $id)->whereNull('claimed_at')
                    ->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
                $this->audit->internal($actor, $tenant, $this->context->membership(), 'employee_invite.delivery_failed', 'employee_invite', $id);
            });
            throw ValidationException::withMessages(['recipient_email' => 'Falha na entrega. Confira o e-mail e envie um novo convite.']);
        }

        return null;
    }

    public function claim(Tenant $tenant, #[\SensitiveParameter] string $token, string $email, #[\SensitiveParameter] string $password): void
    {
        $hash = hash('sha256', $token);
        DB::transaction(function () use ($tenant, $hash, $email, $password) {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $invite = DB::table('employee_invites')->where('tenant_id', $tenant->id)->where('token_hash', $hash)->whereNull('claimed_at')->whereNull('revoked_at')->where('expires_at', '>', now())->lockForUpdate()->first();
            if (! self::available($tenant) || ! $invite || $invite->recipient_email !== Str::lower(trim($email)) || strlen($password) > 72) {
                $this->deny();
            }
            $issuer = TenantMembership::query()->where('tenant_id', $tenant->id)->find($invite->requested_by_membership_id);
            if (! $issuer || ! $this->permissions->hasCurrentGrant($issuer, PermissionKey::UsersManage)) {
                $this->deny();
            }
            $user = User::query()->where('email', $invite->recipient_email)->lockForUpdate()->first();
            if ($invite->recipient_user_id !== null && $user?->id !== $invite->recipient_user_id) {
                $this->deny();
            }
            if ($user) {
                if ($user->disabled_at || $user->is_platform_admin || ! Hash::check($password, $user->password) || $user->memberships()->where('tenant_id', $tenant->id)->exists()) {
                    $this->deny();
                }
            } else {
                if (mb_strlen($password) < 12) {
                    throw ValidationException::withMessages(['password' => 'Escolha uma senha com pelo menos 12 caracteres.']);
                }
                $user = User::create(['name' => $invite->recipient_name, 'email' => $invite->recipient_email, 'password' => $password]);
            }
            $membership = $user->memberships()->make(['status' => MembershipStatus::Active, 'joined_at' => now()]);
            $membership->tenant()->associate($tenant);
            $membership->save();
            DB::table('employee_invites')->where('id', $invite->id)->update(['claimed_at' => now(), 'claimed_membership_id' => $membership->id, 'updated_at' => now()]);
            $this->audit->internal($user, $tenant, $membership, 'employee_invite.claimed', 'employee_invite', $invite->id);
        }, 3);
    }

    public function revoke(User $actor, int $inviteId): void
    {
        $this->transaction->run(function () use ($actor, $inviteId) {
            Gate::forUser($actor)->authorize(PermissionKey::UsersManage->value);
            $updated = DB::table('employee_invites')->where('tenant_id', $this->context->tenantId())->where('id', $inviteId)->whereNull('claimed_at')->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            if ($updated) {
                $this->audit->current($actor, 'employee_invite.revoked', 'employee_invite', $inviteId);
            }
        });
    }

    public function changeStatus(User $actor, TenantMembership $target, bool $active): void
    {
        $this->transaction->run(function () use ($actor, $target, $active) {
            Gate::forUser($actor)->authorize(PermissionKey::UsersManage->value);
            $target = TenantMembership::query()->where('tenant_id', $this->context->tenantId())->findOrFail($target->id);
            abort_if($target->user_id === $actor->id || $target->user->is_platform_admin
                || $target->id === $this->context->tenant()->owner_membership_id, 403);
            $keys = DB::table('tenant_user_role as assignment')->join('role_permission as permission', fn ($join) => $join->on('permission.tenant_id', '=', 'assignment.tenant_id')->on('permission.role_id', '=', 'assignment.role_id'))->join('permissions', 'permissions.id', '=', 'permission.permission_id')->where('assignment.tenant_id', $target->tenant_id)->where('assignment.tenant_user_id', $target->id)->pluck('permissions.key')->all();
            abort_unless($this->permissions->canDelegate($actor, $keys), 403);
            $before = $target->status;
            $target->update(['status' => $active ? MembershipStatus::Active : MembershipStatus::Inactive, 'disabled_at' => $active ? null : now()]);
            $this->audit->current($actor, 'employee.status_changed', 'tenant_user', $target->id, ['status' => $before->value], ['status' => $target->status->value]);
        });
    }

    private function deny(): never
    {
        throw ValidationException::withMessages(['invite' => 'Convite indisponível ou dados de acesso incorretos.']);
    }
}
