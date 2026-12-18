<?php

namespace Tests\Feature\WorkOrders;

use App\Actions\WorkOrders\SaveDirectWorkOrder;
use App\Enums\PermissionKey;
use App\Enums\TenantStatus;
use App\Models\Customer;
use App\Models\DocumentNumber;
use App\Models\DocumentSequence;
use App\Models\OperationalAuthorization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Models\WorkOrderRevision;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class WorkOrderConcurrencyTest extends TestCase
{
    public function test_parallel_release_of_same_and_distinct_work_orders(): void
    {
        // Committed test-only fixture so independent processes can see it.
        // The isolated tenant is deactivated at the end, preserving reservations.
        $this->seed(PermissionSeeder::class);
        $tenant = Tenant::factory()->create(['slug' => 'test-work-orders-'.Str::lower(Str::random(20)), 'legal_name' => 'Concorrência Fictícia DEV-014']);
        $member = TenantMembership::factory()->for($tenant)->create();
        $context = app(TenantContext::class);
        $context->activate($member->user, $tenant);
        $role = Role::factory()->create();
        foreach ([PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease] as $key) {
            RolePermission::query()->create(['role_id' => $role->id, 'permission_id' => Permission::query()->where('key', $key->value)->sole()->id]);
        }
        TenantUserRole::query()->create(['role_id' => $role->id, 'tenant_user_id' => $member->id]);
        $customer = new Customer(['person_type' => 'company', 'legal_name' => 'Cliente fictício']);
        $customer->internal_code = 'CLI-DEMO';
        $customer->save();
        $service = Service::factory()->create(['requires_asset' => false, 'active' => true, 'compatibility_mode' => 'all']);
        $draft = fn () => app(SaveDirectWorkOrder::class)->execute($member->user, [
            'customer_id' => $customer->id, 'direct_reason' => 'Contrato fictício', 'scope' => 'Escopo demo', 'coordinator_membership_id' => $member->id,
            'items' => [['service_id' => $service->id, 'quantity' => '1.250', 'planned_mode' => 'field']],
        ]);
        $first = $draft();
        $keys = [$first, $first, $draft(), $draft()];
        $processes = [];
        try {
            DB::beginTransaction();
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            foreach ($keys as $key) {
                $process = new Process([
                    PHP_BINARY, base_path('tests/Fixtures/work-order-worker.php'), $tenant->slug,
                    (string) $member->user_id, (string) $key->id, $key->fingerprint(),
                ], base_path(), ['APP_ENV' => 'testing'], timeout: 30);
                $process->start();
                $processes[] = $process;
            }

            // Workers establish their separate DB connections before the lock
            // is released. None can finish allocation while it is held.
            $deadline = microtime(true) + 15;
            do {
                $ready = collect($processes)->every(fn (Process $process) => str_contains($process->getOutput(), 'READY:'));
                if (! $ready) {
                    usleep(50_000);
                }
            } while (! $ready && microtime(true) < $deadline);
            $this->assertTrue($ready, 'Workers did not reach the lock barrier.');
            foreach ($processes as $process) {
                $this->assertTrue($process->isRunning());
                $this->assertStringNotContainsString('RESULT:', $process->getOutput());
            }
            DB::commit();

            $results = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                $this->assertMatchesRegularExpression('/RESULT:\{.+\}/', $process->getOutput());
                preg_match('/RESULT:(\{.+\})/', $process->getOutput(), $matches);
                $results[] = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
            }

            $this->assertCount(4, array_unique(array_column($results, 'connection')));
            $this->assertSame($results[0]['id'], $results[1]['id']);
            $this->assertCount(3, array_unique(array_column($results, 'number')));
            $this->assertSame(3, DocumentSequence::sole()->counters()->sole()->last_allocated);
            $this->assertSame(3, OperationalAuthorization::count());
            $this->assertSame(3, DocumentNumber::where('state', 'assigned')->count());
            $this->assertSame(3, WorkOrderRevision::where('status', 'released')->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
            $context->clear();
            $member->user->update(['disabled_at' => now()]);
            $tenant->update(['status' => TenantStatus::Inactive]);
        }
    }
}
