<?php

namespace App\Actions\Authorization;

use App\Models\Role;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;

final class ManageRoleAssignment
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private TenantContext $context,
        private ActivityRecorder $audit,
    ) {}

    public function assign(User $actor, TenantMembership $target, Role $role): TenantUserRole
    {
        return $this->transaction->run(function () use ($actor, $target, $role) {
            $target = $this->findMembership($target);
            $role = Role::query()->findOrFail($role->getKey());
            Gate::forUser($actor)->authorize('assign', [$role, $target]);

            $assignment = TenantUserRole::query()->firstOrCreate(['tenant_user_id' => $target->id, 'role_id' => $role->id]);
            if ($assignment->wasRecentlyCreated) {
                $this->audit->current($actor, 'role.assigned', 'tenant_user', $target->id, after: ['role_id' => $role->id]);
            }

            return $assignment;
        });
    }

    public function revoke(User $actor, TenantMembership $target, Role $role): void
    {
        $this->transaction->run(function () use ($actor, $target, $role) {
            $target = $this->findMembership($target);
            $role = Role::query()->findOrFail($role->getKey());
            Gate::forUser($actor)->authorize('revoke', [$role, $target]);

            if (TenantUserRole::query()->where('tenant_user_id', $target->id)->where('role_id', $role->id)->delete()) {
                $this->audit->current($actor, 'role.revoked', 'tenant_user', $target->id, before: ['role_id' => $role->id]);
            }
        });
    }

    private function findMembership(TenantMembership $target): TenantMembership
    {
        return TenantMembership::query()->where('tenant_id', $this->context->tenantId())->findOrFail($target->id);
    }
}
