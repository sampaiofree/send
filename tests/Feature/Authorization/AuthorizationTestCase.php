<?php

namespace Tests\Feature\Authorization;

use App\Enums\PermissionKey;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Services\Tenancy\TenantContext;
use Closure;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

abstract class AuthorizationTestCase extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    protected function activate(TenantMembership $membership): void
    {
        $context = app(TenantContext::class);
        $context->clear();
        $context->activate($membership->user, $membership->tenant);
    }

    protected function roleFor(TenantMembership $membership, PermissionKey ...$keys): Role
    {
        $role = $this->roleWith($keys);
        TenantUserRole::factory()->for($role)->for($membership, 'membership')->create();

        return $role;
    }

    protected function roleWith(array $keys): Role
    {
        $role = Role::factory()->create();

        foreach ($keys as $key) {
            RolePermission::factory()->for($role)->for(Permission::query()->where('key', $key->value)->firstOrFail())->create();
        }

        return $role;
    }

    protected function assertDenied(Closure $action): void
    {
        try {
            $action();
            $this->fail('The operation should have been denied.');
        } catch (AuthorizationException|ModelNotFoundException) {
            $this->addToAssertionCount(1);
        }
    }
}
