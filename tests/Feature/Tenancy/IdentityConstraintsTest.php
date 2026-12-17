<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IdentityConstraintsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_unique_slugs_and_normalized_emails_are_enforced_by_mysql(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create();

        $this->assertMysqlError(1062, fn () => Tenant::factory()->create(['slug' => $tenant->slug]));
        $this->assertMysqlError(1062, fn () => User::factory()->create(['email' => strtoupper($user->email)]));
    }

    public function test_membership_unique_pair_and_parent_foreign_keys_are_enforced(): void
    {
        $first = TenantMembership::factory()->create();
        $second = TenantMembership::factory()->for($first->user)->create();
        $this->assertNotSame($first->tenant_id, $second->tenant_id);

        $this->assertMysqlError(1062, fn () => TenantMembership::factory()->for($first->tenant)->for($first->user)->create());

        $values = ['status' => 'active', 'joined_at' => now()];
        $this->assertMysqlError(1452, fn () => DB::table('tenant_user')->insert($values + ['tenant_id' => 0, 'user_id' => $first->user_id]));
        $this->assertMysqlError(1452, fn () => DB::table('tenant_user')->insert($values + ['tenant_id' => $first->tenant_id, 'user_id' => 0]));

        $this->assertMysqlError(1451, fn () => $first->tenant->delete());
        $this->assertMysqlError(1451, fn () => $first->user->delete());
        $this->assertDatabaseHas('tenant_user', ['id' => $first->id]);
    }

    public function test_status_check_constraints_reject_invalid_or_noncanonical_states(): void
    {
        $membership = TenantMembership::factory()->create();

        foreach (['unknown', 'ACTIVE', 'active '] as $status) {
            $this->assertMysqlError(3819, fn () => DB::table('tenant_user')->where('id', $membership->id)->update(['status' => $status]));
            $this->assertMysqlError(3819, fn () => DB::table('tenants')->where('id', $membership->tenant_id)->update(['status' => $status]));
        }
    }

    private function assertMysqlError(int $code, Closure $action): void
    {
        try {
            $action();
            $this->fail('MySQL should have rejected this operation.');
        } catch (QueryException $exception) {
            $this->assertSame($code, $exception->errorInfo[1]);
        }
    }
}
