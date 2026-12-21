<?php

namespace App\Policies;

use App\Enums\PermissionKey;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;

class RolePolicy
{
    public function __construct(private PermissionResolver $permissions, private TenantContext $context) {}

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
        return $this->canManage($actor, new Collection([$role]), false);
    }

    public function delete(User $actor, Role $role): bool
    {
        return $this->deleteMany($actor, new Collection([$role]));
    }

    /** @param Collection<int, Role> $roles */
    public function deleteMany(User $actor, Collection $roles): bool
    {
        return $this->canManage($actor, $roles, true);
    }

    private function canManage(User $actor, Collection $roles, bool $deleting): bool
    {
        $membership = $this->permissions->activeMembership($actor);
        if (! $membership || $roles->isEmpty() || ! $this->permissions->allows($actor, PermissionKey::RolesManage)
            || $roles->contains(fn (Role $role) => $role->tenant_id !== $membership->tenant_id)) {
            return false;
        }

        $relations = ['membershipAssignments', 'permissionAssignments.permission'];
        if ($this->permissions->isRendering()) {
            $roles->loadMissing($relations);
        } else {
            $roles->load($relations);
        }

        $assigned = $roles->flatMap(fn (Role $role) => $role->membershipAssignments->pluck('tenant_user_id'));
        if (! $this->context->hasFullAccess() && ($roles->contains($this->context->actingRoleId())
            || $assigned->containsStrict($membership->id)
            || ($deleting && $assigned->containsStrict($this->context->tenant()->owner_membership_id)))) {
            return false;
        }

        if ($deleting && $assigned->isNotEmpty() && ! $this->permissions->allows($actor, PermissionKey::RolesAssign)) {
            return false;
        }

        $keys = $roles->flatMap(fn (Role $role) => $role->permissionAssignments->pluck('permission.key'));

        return $this->permissions->canDelegate($actor, $keys->all());
    }

    public function manageAssignments(User $actor, TenantMembership $target): bool
    {
        $membership = $this->permissions->activeMembership($actor);

        return $membership !== null && $target->tenant_id === $membership->tenant_id
            && $this->permissions->allows($actor, PermissionKey::RolesAssign)
            && ($this->context->hasFullAccess() || ($target->id !== $membership->id
                && $target->id !== $this->context->tenant()->owner_membership_id));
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
            && $this->manageAssignments($actor, $target)
            && $this->canDelegateRole($actor, $role);
    }

    private function canDelegateRole(User $actor, Role $role): bool
    {
        if ($this->permissions->isRendering() && $role->relationLoaded('permissionAssignments')) {
            return $this->permissions->canDelegate($actor, $role->permissionAssignments->pluck('permission.key')->all());
        }
        $keys = RolePermission::query()->where('role_id', $role->id)
            ->join('permissions', 'permissions.id', '=', 'role_permission.permission_id')
            ->pluck('permissions.key')->all();

        return $this->permissions->canDelegate($actor, $keys);
    }
}
