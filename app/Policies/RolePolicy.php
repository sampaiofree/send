<?php

namespace App\Policies;

use App\Enums\PermissionKey;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;

class RolePolicy
{
    public function __construct(private PermissionResolver $permissions) {}

    public function viewAny(User $actor): bool
    {
        return $this->permissions->allows($actor, PermissionKey::RolesManage)
            || $this->permissions->allows($actor, PermissionKey::RolesAssign);
    }

    public function view(User $actor, Role $role): bool
    {
        $membership = $this->permissions->activeMembership($actor);

        return $membership !== null && $role->tenant_id === $membership->tenant_id && $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->permissions->allows($actor, PermissionKey::RolesManage);
    }

    public function update(User $actor, Role $role): bool
    {
        $membership = $this->permissions->activeMembership($actor);

        return $membership !== null
            && $role->tenant_id === $membership->tenant_id
            && $this->permissions->allows($actor, PermissionKey::RolesManage)
            && ! TenantUserRole::query()->where('tenant_user_id', $membership->id)->where('role_id', $role->id)->exists()
            && $this->canDelegateRole($actor, $role);
    }

    public function assign(User $actor, Role $role, TenantMembership $target): bool
    {
        return $role->active
            && $this->canChangeAssignment($actor, $role, $target)
            && TenantMembership::query()->authorizedFor($target->user)->whereKey($target->id)->exists();
    }

    public function revoke(User $actor, Role $role, TenantMembership $target): bool
    {
        return $this->canChangeAssignment($actor, $role, $target);
    }

    private function canChangeAssignment(User $actor, Role $role, TenantMembership $target): bool
    {
        $membership = $this->permissions->activeMembership($actor);

        return $membership !== null
            && $role->tenant_id === $membership->tenant_id
            && $target->tenant_id === $membership->tenant_id
            && $target->id !== $membership->id
            && $this->permissions->allows($actor, PermissionKey::RolesAssign)
            && $this->canDelegateRole($actor, $role);
    }

    private function canDelegateRole(User $actor, Role $role): bool
    {
        $keys = RolePermission::query()->where('role_id', $role->id)
            ->join('permissions', 'permissions.id', '=', 'role_permission.permission_id')
            ->pluck('permissions.key')->all();

        return $this->permissions->canDelegate($actor, $keys);
    }
}
