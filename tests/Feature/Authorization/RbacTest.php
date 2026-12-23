<?php

namespace Tests\Feature\Authorization;

use App\Actions\Authorization\ManageRoleAssignment;
use App\Actions\Authorization\SaveRole;
use App\Enums\PermissionKey as Key;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\TenantRoleSeeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

class RbacTest extends AuthorizationTestCase
{
    public function test_retired_case_grants_are_preserved_without_granting_access_when_a_profile_is_edited(): void
    {
        $membership = TenantMembership::factory()->create();
        $this->activate($membership);
        $this->roleFor($membership, Key::RolesManage, Key::CustomerRequestsView);
        $role = $this->roleWith([]);
        foreach (Key::RETIRED as $key) {
            $permission = Permission::firstOrCreate(['key' => $key]);
            RolePermission::factory()->for($role)->for($permission)->create();
        }

        app(SaveRole::class)->execute($membership->user, $role, 'Consulta', null, true, [Key::CustomerRequestsView]);
        $this->assertEqualsCanonicalizing([...Key::RETIRED, Key::CustomerRequestsView->value], $role->refresh()->permissionAssignments->pluck('permission.key')->all());
        TenantUserRole::factory()->for($role)->for($membership, 'membership')->create();
        foreach (Key::RETIRED as $key) {
            $this->assertFalse($membership->user->can($key));
        }
    }

    public function test_multiple_roles_grant_the_union_of_their_active_permissions(): void
    {
        $membership = TenantMembership::factory()->create();
        $this->activate($membership);
        $this->roleFor($membership, Key::CustomersManage);
        $this->roleFor($membership, Key::ExecutionsRecord, Key::CustomersManage);

        $gate = Gate::forUser($membership->user);
        $this->assertTrue($gate->allows(Key::CustomersManage->value));
        $this->assertTrue($gate->allows(Key::ExecutionsRecord->value));
        $this->assertFalse($gate->allows(Key::CertificatesCancel->value));
        $this->assertFalse($gate->allows('unknown.permission'));
        $this->assertTrue($membership->user->hasPermission(Key::ExecutionsRecord));

        // A valid membership in the same tenant does not make it the actor.
        $other = TenantMembership::factory()->for($membership->tenant)->create();
        $this->roleFor($other, Key::CustomersManage);
        $this->assertFalse(Gate::forUser($other->user)->allows(Key::CustomersManage->value));
    }

    public function test_the_same_user_has_different_permissions_in_different_tenants(): void
    {
        $first = TenantMembership::factory()->create();
        $second = TenantMembership::factory()->for($first->user)->create();
        $this->activate($first);
        $this->roleFor($first, Key::CustomersManage);
        $this->activate($second);
        $this->roleFor($second, Key::ExecutionsRecord);

        $gate = Gate::forUser($first->user);
        $this->assertFalse($gate->allows(Key::CustomersManage->value));
        $this->assertTrue($gate->allows(Key::ExecutionsRecord->value));

        $this->activate($first);
        $this->assertTrue($gate->allows(Key::CustomersManage->value));
        $this->assertFalse($gate->allows(Key::ExecutionsRecord->value));
    }

    public function test_revocation_and_disabled_roles_are_reflected_without_cached_permissions(): void
    {
        $membership = TenantMembership::factory()->create();
        $this->activate($membership);
        $role = $this->roleFor($membership, Key::CustomersManage, Key::AssetsManage);
        $gate = Gate::forUser($membership->user);
        $this->assertTrue($gate->allows(Key::CustomersManage->value));

        RolePermission::query()->where('role_id', $role->id)->where('permission_id', Permission::query()->where('key', Key::CustomersManage->value)->value('id'))->delete();
        $this->assertFalse($gate->allows(Key::CustomersManage->value));
        $this->assertTrue($gate->allows(Key::AssetsManage->value));

        $role->update(['active' => false]);
        $this->assertFalse($gate->allows(Key::AssetsManage->value));
        $role->update(['active' => true]);
        $this->assertTrue($gate->allows(Key::AssetsManage->value));

        TenantUserRole::query()->where('role_id', $role->id)->delete();
        $this->assertFalse($gate->allows(Key::AssetsManage->value));
    }

    public function test_disabled_membership_and_user_revoke_operational_permissions_in_existing_context(): void
    {
        $membership = TenantMembership::factory()->create();
        $this->activate($membership);
        $this->roleFor($membership, Key::CustomersManage);
        $gate = Gate::forUser($membership->user);
        $this->assertTrue($gate->allows(Key::CustomersManage->value));

        $membership->update(['disabled_at' => now()]);
        $this->assertFalse($gate->allows(Key::CustomersManage->value));

        $membership->update(['disabled_at' => null]);
        $this->assertTrue($gate->allows(Key::CustomersManage->value));
        User::query()->whereKey($membership->user_id)->update(['disabled_at' => now()]);
        $this->assertFalse($gate->allows(Key::CustomersManage->value));
    }

    public function test_privilege_escalation_is_rejected_by_role_and_assignment_actions(): void
    {
        $manager = TenantMembership::factory()->create();
        $target = TenantMembership::factory()->for($manager->tenant)->create();
        $this->activate($manager);
        $managerRole = $this->roleFor($manager, Key::RolesManage, Key::RolesAssign, Key::CustomersManage);
        $higherRole = $this->roleWith([Key::CertificatesCancel]);
        $delegatedRole = $this->roleWith([Key::CustomersManage]);

        $save = app(SaveRole::class);
        $assignment = app(ManageRoleAssignment::class);
        $this->assertDenied(fn () => $assignment->assign($manager->user, $manager, $higherRole));
        $this->assertDenied(fn () => $assignment->assign($manager->user, $target, $higherRole));
        $this->assertDenied(fn () => $save->execute($manager->user, $managerRole, 'Alteração própria', null, true, [Key::RolesManage]));
        $this->assertDenied(fn () => $save->execute($manager->user, null, 'Privilégio indevido', null, true, [Key::CertificatesCancel]));
        $this->assertDenied(fn () => $save->execute($manager->user, $higherRole, 'Papel privilegiado', null, true, [Key::CustomersManage]));
        $this->assertDenied(fn () => $save->execute($manager->user, null, 'Chave inválida', null, true, ['unknown.permission']));
        $this->assertFalse(Gate::forUser($manager->user)->allows(Key::CertificatesCancel->value));

        $assignment->assign($manager->user, $target, $delegatedRole);
        $assignment->assign($manager->user, $target, $delegatedRole);
        $this->assertSame(1, TenantUserRole::query()->where('tenant_user_id', $target->id)->count());
        $this->activate($target);
        $this->assertTrue(Gate::forUser($target->user)->allows(Key::CustomersManage->value));

        $this->activate($manager);
        $assignment->revoke($manager->user, $target, $delegatedRole);
        $this->activate($target);
        $this->assertFalse(Gate::forUser($target->user)->allows(Key::CustomersManage->value));
    }

    public function test_assignment_rejects_roles_and_memberships_from_another_tenant(): void
    {
        $manager = TenantMembership::factory()->create();
        $target = TenantMembership::factory()->for($manager->tenant)->create();
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $foreignRole = $this->roleWith([Key::CustomersManage]);
        $this->activate($manager);
        $this->roleFor($manager, Key::RolesAssign, Key::CustomersManage);
        $localRole = $this->roleWith([Key::CustomersManage]);

        $assignment = app(ManageRoleAssignment::class);
        $this->assertFalse(Gate::forUser($manager->user)->allows('assign', [$foreignRole, $target]));
        $this->assertDenied(fn () => $assignment->assign($manager->user, $target, $foreignRole));
        $this->assertDenied(fn () => $assignment->assign($manager->user, $foreign, $localRole));
        $this->assertDatabaseMissing('tenant_user_role', ['tenant_user_id' => $target->id, 'role_id' => $foreignRole->id]);
        $this->assertDatabaseMissing('tenant_user_role', ['tenant_user_id' => $foreign->id, 'role_id' => $localRole->id]);
    }

    public function test_role_creation_and_updates_replace_grants_and_deny_unprivileged_members(): void
    {
        $manager = TenantMembership::factory()->create();
        $target = TenantMembership::factory()->for($manager->tenant)->create();
        $this->activate($manager);
        $this->roleFor($manager, Key::RolesManage, Key::RolesAssign, Key::CustomersManage, Key::AssetsManage);
        $save = app(SaveRole::class);

        $role = $save->execute($manager->user, null, 'Papel delegado', null, true, [Key::CustomersManage]);
        app(ManageRoleAssignment::class)->assign($manager->user, $target, $role);
        $this->activate($target);
        $this->assertTrue(Gate::forUser($target->user)->allows(Key::CustomersManage->value));
        $this->assertDenied(fn () => $save->execute($target->user, null, 'Indevido', null, true, []));
        $this->assertDenied(fn () => app(ManageRoleAssignment::class)->assign($target->user, $manager, $role));

        $this->activate($manager);
        $save->execute($manager->user, $role, 'Papel delegado', null, true, [Key::AssetsManage]);
        $this->activate($target);
        $this->assertFalse(Gate::forUser($target->user)->allows(Key::CustomersManage->value));
        $this->assertTrue(Gate::forUser($target->user)->allows(Key::AssetsManage->value));
    }

    public function test_platform_admin_has_no_implicit_operational_permission_and_context_is_required(): void
    {
        $admin = User::factory()->platformAdmin()->create();
        $gate = Gate::forUser($admin);
        $this->assertFalse($gate->allows(Key::RolesManage->value));

        $membership = TenantMembership::factory()->for($admin)->create();
        $this->activate($membership);
        $this->assertFalse($gate->allows(Key::CustomersManage->value));
        $this->roleFor($membership, Key::CustomersManage);
        $this->assertTrue($gate->allows(Key::CustomersManage->value));
        app(TenantContext::class)->clear();
        $this->assertFalse($gate->allows(Key::CustomersManage->value));
    }

    public function test_http_gate_uses_the_authorized_route_context_and_denies_other_tenants(): void
    {
        $first = TenantMembership::factory()->create();
        $second = TenantMembership::factory()->for($first->user)->create();
        $this->activate($first);
        $this->roleFor($first, Key::CustomersManage);

        Route::middleware(['web', 'tenant.context', 'can:customers.manage'])
            ->get('/test-rbac/{tenant}', fn () => ['allowed' => true]);

        $this->actingAs($first->user)
            ->getJson('/test-rbac/'.$first->tenant->slug)->assertOk()->assertJson(['allowed' => true]);
        $this->getJson('/test-rbac/'.$second->tenant->slug.'?tenant_id='.$first->tenant_id)->assertForbidden();
    }

    public function test_seeders_are_idempotent_and_do_not_assign_roles_or_restore_revoked_grants(): void
    {
        $membership = TenantMembership::factory()->create();
        $this->activate($membership);
        $this->seed([PermissionSeeder::class, TenantRoleSeeder::class]);
        $this->assertSame(count(Key::cases()), Permission::query()->whereNotIn('key', Key::RETIRED)->count());
        $this->assertSame(3, Role::query()->count());
        $this->assertSame(0, TenantUserRole::query()->count());
        $role = Role::query()->where('name', 'Comercial')->firstOrFail();
        RolePermission::query()->where('role_id', $role->id)->delete();

        $this->seed([PermissionSeeder::class, TenantRoleSeeder::class]);
        $this->assertSame(count(Key::cases()), Permission::query()->whereNotIn('key', Key::RETIRED)->count());
        $this->assertSame(3, Role::query()->count());
        $this->assertSame(0, RolePermission::query()->where('role_id', $role->id)->count());
        $this->assertFalse(Gate::forUser($membership->user)->allows(Key::RolesManage->value));
    }
}
