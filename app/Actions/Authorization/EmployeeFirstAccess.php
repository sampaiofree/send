<?php

namespace App\Actions\Authorization;

use App\Enums\MembershipStatus;
use App\Enums\PermissionKey;
use App\Models\EmployeeInvite;
use App\Models\Role;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Authorization\InitialPassword;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class EmployeeFirstAccess
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private TenantContext $context,
        private PermissionResolver $permissions,
        private InitialPassword $passwords,
        private ManageRoleAssignment $assignments,
        private ActivityRecorder $audit,
    ) {}

    private function authorized(User $actor): bool
    {
        return Gate::forUser($actor)->check([PermissionKey::UsersManage->value, PermissionKey::RolesAssign->value])
            && ManageEmployeeAccess::available($this->context->tenant());
    }

    private function roles(User $actor): Builder
    {
        $keys = $this->permissions->delegableKeys($actor);

        return Role::query()->where('active', true)
            ->whereDoesntHave('permissionAssignments.permission', fn (Builder $query) => $query->whereNotIn('key', $keys));
    }

    /** @return array<int, string> */
    public function delegableRoles(User $actor): array
    {
        return $this->authorized($actor) ? $this->roles($actor)->orderBy('name')->pluck('name', 'id')->all() : [];
    }

    /** @return array{email: string, password: string} */
    public function create(User $actor, string $name, string $email, int $roleId): array
    {
        $email = Str::lower(trim($email));

        return $this->transaction->run(function () use ($actor, $name, $email, $roleId) {
            throw_unless($this->authorized($actor), AuthorizationException::class);
            $data = Validator::make(['name' => trim($name), 'email' => $email], [
                'name' => 'required|string|max:255',
                'email' => 'required|email|max:255',
            ])->validate();
            $role = $this->roles($actor)->find($roleId);
            if (! $role) {
                throw ValidationException::withMessages(['role_id' => 'Escolha um perfil ativo que você possa atribuir.']);
            }

            $existing = User::whereEmail($email)->first(['id']);
            if ($existing) {
                $member = $existing->memberships()->where('tenant_id', $this->context->tenantId())->first(['status']);
                throw ValidationException::withMessages(['email' => match ($member?->status) {
                    MembershipStatus::Inactive => 'Este usuário está inativo. Na lista de usuários, use a opção Reativar acesso.',
                    MembershipStatus::Active => 'Esta pessoa já faz parte da equipe. Consulte o acesso na lista de usuários.',
                    default => 'Cadastro direto indisponível para este e-mail. Para vincular uma conta existente, use a aba Convites.',
                }]);
            }

            $user = new User($data + ['password' => Str::random(48)]);
            try {
                $temporary = $this->passwords->issue($user);
            } catch (UniqueConstraintViolationException) {
                // A concurrent registration won the unique users.email constraint.
                throw ValidationException::withMessages(['email' => 'Este e-mail não está disponível para cadastro direto. Atualize a lista de usuários.']);
            }
            $member = $user->memberships()->make(['status' => MembershipStatus::Active, 'joined_at' => now()]);
            $member->tenant()->associate($this->context->tenant());
            $member->save();
            $this->audit->current($actor, 'employee.created', 'tenant_user', $member->id);
            $this->assignments->assign($actor, $member, $role);

            $pending = EmployeeInvite::query()->where('recipient_email', $email)->whereNull('claimed_at')
                ->whereNull('revoked_at')->where('expires_at', '>', now())->lockForUpdate()->get();
            foreach ($pending as $invite) {
                $invite->revoked_at = now();
                $invite->save();
                $this->audit->current($actor, 'employee_invite.revoked', 'employee_invite', $invite->id);
            }

            return ['email' => $email, 'password' => $temporary];
        });
    }

    public function canReissue(User $actor, TenantMembership $target): bool
    {
        if (! $this->authorized($actor) || $target->tenant_id !== $this->context->tenantId()) {
            return false;
        }
        if (! $this->permissions->isRendering()) {
            $target = $this->context->tenant()->memberships()->find($target->id);
        }

        return $target && $this->mayReplacePassword($actor, $target);
    }

    private function mayReplacePassword(User $actor, TenantMembership $target): bool
    {
        $user = $target->user;
        if (! $user->initial_password_hash || $target->user_id === $actor->id
            || $target->id === $this->context->tenant()->owner_membership_id
            || $target->status !== MembershipStatus::Active || $target->disabled_at || $user->disabled_at || $user->is_platform_admin) {
            return false;
        }

        $exclusive = $this->permissions->isRendering()
            ? $user->exclusive_first_access
            : $this->passwords->eligibleEmployee($target, $user);
        if (! $exclusive) {
            return false;
        }

        $target->loadMissing('roleAssignments.role.permissionAssignments.permission');
        $keys = $target->roleAssignments->flatMap(fn ($assignment) => $assignment->role->permissionAssignments->pluck('permission.key'));

        return $this->permissions->canDelegate($actor, $keys->all());
    }

    /** @return array{email: string, password: string} */
    public function reissue(User $actor, TenantMembership $target): array
    {
        return $this->transaction->run(function () use ($actor, $target) {
            throw_unless($this->authorized($actor), AuthorizationException::class);
            $member = $this->context->tenant()->memberships()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $user = $member->user()->lockForUpdate()->firstOrFail();
            $member->setRelation('user', $user)->setRelation('tenant', $this->context->tenant());
            throw_unless($this->mayReplacePassword($actor, $member), AuthorizationException::class);
            $temporary = $this->passwords->issue($user);
            $this->audit->current($actor, 'employee.initial_password_reissued', 'tenant_user', $member->id);

            return ['email' => $user->email, 'password' => $temporary];
        });
    }
}
