<?php

namespace Database\Factories;

use App\Enums\PermissionKey;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RolePermission> */
class RolePermissionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'role_id' => Role::factory(),
            'permission_id' => fn () => Permission::query()->firstOrCreate(['key' => PermissionKey::CustomersManage->value])->id,
        ];
    }
}
