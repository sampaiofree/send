<?php

namespace App\Actions\Authorization;

use App\Enums\PermissionKey;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Authorization\PermissionResolver;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final class SaveRole
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private PermissionResolver $permissions,
    ) {}

    /** @param list<PermissionKey> $permissionKeys */
    public function execute(User $actor, ?Role $role, string $name, ?string $description, bool $active, array $permissionKeys): Role
    {
        return $this->transaction->run(function () use ($actor, $role, $name, $description, $active, $permissionKeys) {
            if ($role) {
                $role = Role::query()->findOrFail($role->getKey());
                Gate::forUser($actor)->authorize('update', $role);
            } else {
                Gate::forUser($actor)->authorize('create', Role::class);
                $role = new Role;
            }

            $keys = array_values(array_unique(array_map(function ($permission) {
                if (! $permission instanceof PermissionKey) {
                    throw new AuthorizationException;
                }

                return $permission->value;
            }, $permissionKeys)));

            throw_unless($this->permissions->canDelegate($actor, $keys), AuthorizationException::class);

            $ids = Permission::query()->whereIn('key', $keys)->pluck('id')->all();
            throw_unless(count($ids) === count($keys), AuthorizationException::class);

            $data = Validator::make(['name' => trim($name), 'description' => $description], [
                'name' => ['required', 'string', 'max:120'],
                'description' => ['nullable', 'string', 'max:10000'],
            ])->validate();

            $role->fill($data + ['active' => $active])->save();

            RolePermission::query()->where('role_id', $role->id)->whereNotIn('permission_id', $ids)->delete();

            foreach ($ids as $id) {
                RolePermission::query()->firstOrCreate(['role_id' => $role->id, 'permission_id' => $id]);
            }

            return $role;
        });
    }
}
