<?php

namespace Tests\Feature\Certificates;

use App\Actions\Executions\RecordExecutionItem;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Actions\WorkOrders\SaveDirectWorkOrder;
use App\Enums\PermissionKey;
use App\Enums\TenantStatus;
use App\Models\Certificate;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class CertificateDraftConcurrencyTest extends TestCase
{
    public function test_two_technicians_start_the_same_execution_only_once(): void
    {
        $this->seed(PermissionSeeder::class);
        $tenant = Tenant::factory()->create(['slug' => 'test-drafts-'.Str::lower(Str::random(20))]);
        $members = TenantMembership::factory()->count(2)->for($tenant)->create();
        $member = $members->first();
        $actor = $member->user;
        $context = app(TenantContext::class);
        $context->activate($actor, $tenant);
        $workers = [];
        try {
            $role = Role::factory()->create();
            foreach ([PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease, PermissionKey::ExecutionsRecord, PermissionKey::CertificatesDraft] as $permission) {
                RolePermission::factory()->for($role)->for(Permission::where('key', $permission->value)->sole())->create();
            }
            foreach ($members as $technician) {
                TenantUserRole::factory()->for($role)->for($technician, 'membership')->create();
            }
            $customer = new Customer(['person_type' => 'company', 'legal_name' => 'Cliente fictício']);
            $customer->internal_code = 'CLI-DEMO';
            $customer->save();
            $service = Service::factory()->create(['requires_asset' => false, 'requires_document' => true, 'active' => true, 'compatibility_mode' => 'all', 'execution_modes' => 'laboratory']);
            $service->documentDefaults()->create(['classification' => 'non_accredited', 'generation_mode' => 'imported', 'document_kind' => 'certificate']);
            $order = app(SaveDirectWorkOrder::class)->execute($actor, [
                'customer_id' => $customer->id, 'direct_reason' => 'Teste de concorrência', 'scope' => 'Inspeção', 'coordinator_membership_id' => $member->id,
                'items' => [['service_id' => $service->id, 'quantity' => '1', 'planned_mode' => 'laboratory']],
            ]);
            $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), ['authorized_by_name' => 'Cliente fictício', 'method' => 'email', 'reference' => 'TEST', 'occurred_at' => '2025-01-01 09:00:00']);
            $item = app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), [
                'planned_item_id' => $order->releasedRevision->items()->sole()->id, 'service_id' => $service->id,
                'quantity' => '1', 'mode' => 'laboratory', 'status' => 'performed', 'classification' => 'non_accredited', 'performed_on' => '2025-01-03',
            ]);

            DB::beginTransaction();
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            foreach ($members as $technician) {
                $worker = new Process([PHP_BINARY, base_path('tests/Fixtures/certificate-draft-worker.php'), $tenant->slug,
                    (string) $technician->user_id, (string) $item->id], base_path(), ['APP_ENV' => 'testing'], timeout: 30);
                $worker->start();
                $workers[] = $worker;
            }
            foreach ($workers as $worker) {
                $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, 'READY')), $worker->getErrorOutput());
                $this->assertTrue($worker->isRunning());
            }
            DB::commit();
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
                $this->assertStringContainsString('RESULT:'.Certificate::sole()->id, $worker->getOutput());
            }
            $this->assertSame(1, $item->certificates()->sole()->revisions()->count());
            $this->assertSame(1, DB::table('activity_logs')->where('tenant_id', $tenant->id)->where('action', 'certificate.draft_created')->count());
        } finally {
            if (DB::transactionLevel()) {
                DB::rollBack();
            }
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop(1);
                }
            }
            $context->clear();
            foreach ($members as $technician) {
                $technician->user->forceFill(['disabled_at' => now()])->save();
            }
            $tenant->update(['status' => TenantStatus::Inactive]);
        }
    }
}
