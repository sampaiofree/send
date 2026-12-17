<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\TenantUserRole;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TenantUserRole> */
class TenantUserRoleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_user_id' => fn () => app(TenantContext::class)->membership()->id,
            'role_id' => Role::factory(),
        ];
    }
}
