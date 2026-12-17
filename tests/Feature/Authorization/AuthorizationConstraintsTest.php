<?php

namespace Tests\Feature\Authorization;

use App\Enums\PermissionKey as Key;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Service;
use App\Models\TechnicalAuthorization;
use App\Models\TenantMembership;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class AuthorizationConstraintsTest extends AuthorizationTestCase
{
    public function test_rbac_composite_foreign_keys_prevent_cross_tenant_assignments_and_grants(): void
    {
        $local = TenantMembership::factory()->create();
        $foreign = TenantMembership::factory()->create();
        $permission = Permission::query()->where('key', Key::CustomersManage->value)->firstOrFail();
        $this->activate($local);
        $localRole = Role::factory()->create(['name' => 'Mesmo nome']);
        $this->activate($foreign);
        $foreignRole = Role::factory()->create(['name' => 'Mesmo nome']);
        $this->activate($local);

        $this->assertMysqlError(1452, fn () => DB::table('tenant_user_role')->insert([
            'tenant_id' => $local->tenant_id, 'tenant_user_id' => $local->id, 'role_id' => $foreignRole->id,
        ]));
        $this->assertMysqlError(1452, fn () => DB::table('tenant_user_role')->insert([
            'tenant_id' => $local->tenant_id, 'tenant_user_id' => $foreign->id, 'role_id' => $localRole->id,
        ]));
        $this->assertMysqlError(1452, fn () => DB::table('role_permission')->insert([
            'tenant_id' => $local->tenant_id, 'role_id' => $foreignRole->id, 'permission_id' => $permission->id,
        ]));
        $this->assertMysqlError(1452, fn () => DB::table('role_permission')->insert([
            'tenant_id' => $local->tenant_id, 'role_id' => $localRole->id, 'permission_id' => 0,
        ]));

        $assignment = ['tenant_id' => $local->tenant_id, 'tenant_user_id' => $local->id, 'role_id' => $localRole->id];
        $grant = ['tenant_id' => $local->tenant_id, 'role_id' => $localRole->id, 'permission_id' => $permission->id];
        $this->assertTrue(DB::table('tenant_user_role')->insert($assignment));
        $this->assertTrue(DB::table('role_permission')->insert($grant));

        $this->assertMysqlError(1062, fn () => DB::table('tenant_user_role')->insert($assignment));
        $this->assertMysqlError(1062, fn () => DB::table('role_permission')->insert($grant));
        $this->assertMysqlError(1062, fn () => Role::factory()->create(['name' => 'Mesmo nome']));
        $this->assertMysqlError(1451, fn () => DB::table('roles')->where('id', $localRole->id)->delete());
    }

    public function test_technical_authorization_composite_references_checks_and_restricts_are_enforced(): void
    {
        $local = TenantMembership::factory()->create();
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $foreignService = Service::factory()->create(['code' => 'CAL']);
        $this->activate($local);
        $service = Service::factory()->create(['code' => 'CAL']);
        $authorization = TechnicalAuthorization::factory()->for($service)->create();
        $values = [
            'tenant_id' => $local->tenant_id,
            'tenant_user_id' => $local->id,
            'service_id' => $service->id,
            'classification' => 'accredited',
            'valid_from' => '2026-01-01',
            'valid_until' => '2026-12-31',
            'granted_by_membership_id' => $authorization->granted_by_membership_id,
        ];

        foreach ([
            ['tenant_user_id' => $foreign->id],
            ['service_id' => $foreignService->id],
            ['granted_by_membership_id' => $foreign->id],
        ] as $mismatch) {
            $this->assertMysqlError(1452, fn () => DB::table('technical_authorizations')->insert(array_replace($values, $mismatch)));
        }

        $this->assertMysqlError(3819, fn () => DB::table('technical_authorizations')->insert(array_replace($values, ['classification' => 'unknown'])));
        $this->assertMysqlError(3819, fn () => DB::table('technical_authorizations')->insert(array_replace($values, ['valid_until' => '2025-01-01'])));
        $this->assertMysqlError(1451, fn () => DB::table('services')->where('id', $service->id)->delete());
        $this->assertMysqlError(1451, fn () => DB::table('tenant_user')->where('id', $local->id)->delete());
        $this->assertMysqlError(1062, fn () => Service::factory()->create(['code' => 'CAL']));
        $this->assertDatabaseHas('technical_authorizations', ['id' => $authorization->id]);
    }

    private function assertMysqlError(int $code, Closure $action): void
    {
        try {
            $action();
            $this->fail('The database should reject this operation.');
        } catch (QueryException $exception) {
            $this->assertSame($code, $exception->errorInfo[1]);
        }
    }
}
