<?php

namespace Tests\Feature\CustomerRequests;

use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Enums\PermissionKey;
use App\Enums\TenantStatus;
use App\Models\Customer;
use App\Models\DocumentNumber;
use App\Models\Permission;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Models\WorkOrder;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class RequestConversionConcurrencyTest extends TestCase
{
    public function test_two_concurrent_submissions_create_one_proposal(): void
    {
        // Committed test-only fixture so independent processes can see it.
        // The isolated tenant is deactivated at the end, preserving the audit trail.
        $this->seed(PermissionSeeder::class);
        $tenant = Tenant::factory()->create(['slug' => 'test-requests-'.Str::lower(Str::random(20)), 'legal_name' => 'Concorrência Fictícia DEV-029A']);
        $member = TenantMembership::factory()->for($tenant)->create();
        $context = app(TenantContext::class);
        $context->activate($member->user, $tenant);
        $role = Role::factory()->create();
        foreach ([PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert, PermissionKey::ProposalsManage] as $key) {
            RolePermission::query()->create(['role_id' => $role->id, 'permission_id' => Permission::query()->where('key', $key->value)->sole()->id]);
        }
        TenantUserRole::query()->create(['role_id' => $role->id, 'tenant_user_id' => $member->id]);
        $customer = new Customer(['person_type' => 'company', 'legal_name' => 'Cliente fictício']);
        $customer->internal_code = 'CLI-DEMO';
        $customer->save();
        $service = Service::factory()->create(['requires_asset' => false, 'active' => true, 'compatibility_mode' => 'all', 'execution_modes' => 'field', 'suggested_price' => '7.00']);
        $requests = app(ManageCustomerRequests::class);
        $request = $requests->save($member->user, ['customer_id' => $customer->id, 'items' => [['service_id' => $service->id, 'quantity' => 2]]]);
        $requests->submit($member->user, $request, 1);
        $processes = [];
        try {
            DB::beginTransaction();
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            for ($i = 0; $i < 2; $i++) {
                $process = new Process([
                    PHP_BINARY, base_path('tests/Fixtures/request-conversion-worker.php'), $tenant->slug,
                    (string) $member->user_id, (string) $request->id,
                ], base_path(), ['APP_ENV' => 'testing'], timeout: 30);
                $process->start();
                $processes[] = $process;
            }

            // Workers establish their separate DB connections before the lock
            // is released. None can finish conversion while it is held.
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

            $this->assertCount(2, array_unique(array_column($results, 'connection')));
            $this->assertEqualsCanonicalizing(['created', 'rejected'], array_column($results, 'outcome'));
            $this->assertSame(Proposal::sole()->id, $request->proposals()->sole()->id);
            $this->assertSame(1, DB::table('activity_logs')->where('tenant_id', $tenant->id)->where('action', 'customer_request.converted')->count());
            $this->assertSame(0, WorkOrder::count() + DocumentNumber::count());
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
