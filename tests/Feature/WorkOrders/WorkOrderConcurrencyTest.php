<?php

namespace Tests\Feature\WorkOrders;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Executions\ManageExecutionItem;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\WorkOrders\ReleaseWorkOrder;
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
use Tests\Fixtures\AssetFixture;
use Tests\Fixtures\WorkOrderFixture;
use Tests\TestCase;

class WorkOrderConcurrencyTest extends TestCase
{
    public function test_parallel_links_compete_for_the_last_slot(): void
    {
        // Committed test-only fixture so independent processes can see it.
        // The isolated tenant is deactivated at the end, preserving reservations.
        $this->seed(PermissionSeeder::class);
        $tenant = Tenant::factory()->create(['slug' => 'test-work-orders-'.Str::lower(Str::random(20)), 'legal_name' => 'Concorrência Fictícia DEV-014']);
        $member = TenantMembership::factory()->for($tenant)->create();
        $context = app(TenantContext::class);
        $context->activate($member->user, $tenant);
        $role = Role::factory()->create();
        foreach ([PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease, PermissionKey::ExecutionsRecord, PermissionKey::AssetsManage, PermissionKey::AssetTypesManage, PermissionKey::CustomersManage] as $key) {
            RolePermission::query()->create(['role_id' => $role->id, 'permission_id' => Permission::query()->where('key', $key->value)->sole()->id]);
        }
        TenantUserRole::query()->create(['role_id' => $role->id, 'tenant_user_id' => $member->id]);
        $customer = new Customer(['person_type' => 'company', 'legal_name' => 'Cliente fictício']);
        $customer->internal_code = 'CLI-DEMO';
        $customer->save();
        $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Instrumento', 'active' => true, 'fields' => []]);
        $assets = collect(['A', 'B'])->map(fn ($tag) => AssetFixture::existing([
            'customer_id' => $customer->id, 'asset_type_id' => $type->id, 'status' => 'active', 'tag' => $tag,
        ]));
        $service = Service::factory()->create(['requires_asset' => true, 'active' => true, 'compatibility_mode' => 'all', 'execution_modes' => 'field']);
        $order = WorkOrderFixture::accepted($member->user, [
            'customer_id' => $customer->id, 'direct_reason' => 'Teste de concorrência', 'scope' => 'Vaga única', 'coordinator_membership_id' => $member->id,
            'items' => [['service_id' => $service->id, 'quantity' => 1, 'planned_mode' => 'field']],
        ]);
        $processes = [];
        try {
            DB::beginTransaction();
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            foreach ($assets as $asset) {
                $worker = new Process([PHP_BINARY, base_path('tests/Fixtures/work-order-worker.php'), $tenant->slug,
                    (string) $member->user_id, (string) $order->id, 'link-equipment', (string) $asset->id], base_path(), ['APP_ENV' => 'testing'], timeout: 30);
                $worker->start();
                $processes[] = $worker;
            }
            foreach ($processes as $worker) {
                $this->assertTrue($worker->waitUntil(fn ($type, $out) => str_contains($out, 'READY:')), $worker->getErrorOutput());
            }
            DB::commit();
            $results = [];
            foreach ($processes as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
                $results[] = trim(Str::after($worker->getOutput(), PHP_EOL));
            }
            $this->assertEqualsCanonicalizing(['LINKED', 'FULL'], $results);
            $this->assertCount(1, $order->initialRevision->items->sole()->equipmentLinks);

            $order = app(ReleaseWorkOrder::class)->execute($member->user, $order->refresh(), $order->fingerprint());
            $other = TenantMembership::factory()->for($tenant)->create();
            TenantUserRole::query()->create(['role_id' => $role->id, 'tenant_user_id' => $other->id]);
            $argument = $order->releasedRevision->items()->sole()->equipmentLinks()->sole()->asset_id;
            foreach (['start', 'claim'] as $operation) {
                $processes = [];
                DB::beginTransaction();
                Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                foreach ([$member, $other] as $technician) {
                    $worker = new Process([PHP_BINARY, base_path('tests/Fixtures/work-order-worker.php'), $tenant->slug, (string) $technician->user_id, (string) $order->id, $operation, (string) $argument], base_path(), ['APP_ENV' => 'testing'], timeout: 30);
                    $worker->start();
                    $processes[] = $worker;
                }
                foreach ($processes as $worker) {
                    $this->assertTrue($worker->waitUntil(fn ($type, $out) => str_contains($out, 'READY:')), $worker->getErrorOutput());
                }
                DB::commit();
                $results = [];
                foreach ($processes as $worker) {
                    $worker->wait();
                    $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
                    $results[] = trim(Str::after($worker->getOutput(), PHP_EOL));
                }
                $this->assertEqualsCanonicalizing(['OK', 'CONFLICT'], $results);
                $item = $order->executionItems()->sole();
                $this->assertFalse($item->queued);
                if ($operation === 'start') {
                    $owner = $item->responsible;
                    $context->clear();
                    $context->activate($owner->user, $tenant);
                    $record = app(RecordExecutionItem::class);
                    $queued = app(ManageExecutionItem::class)->run($owner->user, $item, $record->fingerprint($item), 'release');
                    $argument = $record->fingerprint($queued);
                } else {
                    $this->assertSame(2, $item->assignment_version);
                }
            }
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
        $draft = fn () => WorkOrderFixture::accepted($member->user, [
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

    public function test_parallel_creation_editing_and_release_of_revisions(): void
    {
        $this->seed(PermissionSeeder::class);
        $tenant = Tenant::factory()->create(['slug' => 'test-work-revisions-'.Str::lower(Str::random(20)), 'legal_name' => 'Concorrência Fictícia DEV-027']);
        $member = TenantMembership::factory()->for($tenant)->create();
        $context = app(TenantContext::class);
        $context->activate($member->user, $tenant);
        $role = Role::factory()->create();
        foreach ([PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRevise, PermissionKey::WorkOrdersRelease] as $key) {
            RolePermission::query()->create(['role_id' => $role->id, 'permission_id' => Permission::query()->where('key', $key->value)->sole()->id]);
        }
        TenantUserRole::query()->create(['role_id' => $role->id, 'tenant_user_id' => $member->id]);
        $customer = new Customer(['person_type' => 'company', 'legal_name' => 'Cliente fictício']);
        $customer->internal_code = 'CLI-REV';
        $customer->save();
        $service = Service::factory()->create(['requires_asset' => false, 'active' => true, 'compatibility_mode' => 'all']);
        $order = WorkOrderFixture::accepted($member->user, ['customer_id' => $customer->id, 'direct_reason' => 'Contrato fictício', 'scope' => 'Escopo inicial', 'coordinator_membership_id' => $member->id, 'items' => [['service_id' => $service->id, 'quantity' => '1.250', 'planned_mode' => 'field']]]);
        $order = app(ReleaseWorkOrder::class)->execute($member->user, $order, $order->fingerprint());
        $numberId = $order->document_number_id;
        try {
            $result = $this->revisionWorkers($tenant, $member, $order->id, 'create', [(string) Str::uuid(), (string) Str::uuid()]);
            $this->assertCount(1, array_filter($result, fn ($row) => isset($row['rejected'])));
            $this->assertSame(1, $order->revisions()->where('status', 'draft')->count());
            $draft = $order->draftRevision()->sole();
            $this->assertSame(1, $draft->revision_no);
            $result = $this->revisionWorkers($tenant, $member, $order->id, 'edit', ['A', 'B'], $draft->id, $draft->fingerprint());
            $this->assertCount(1, array_filter($result, fn ($row) => isset($row['rejected'])));
            $this->assertContains($draft->refresh()->scope, ['Escopo A', 'Escopo B']);
            $result = $this->revisionWorkers($tenant, $member, $order->id, 'release', ['A', 'B'], $draft->id, $draft->fingerprint());
            $this->assertSame($result[0]['id'], $result[1]['id']);
            $this->assertSame($draft->id, $order->refresh()->current_released_revision_id);
            $this->assertSame($numberId, $order->document_number_id);
            $this->assertSame(1, DocumentNumber::query()->count());
            $this->assertSame(1, $order->revisions()->where('status', 'released')->count());
            $this->assertSame(1, $order->revisions()->where('status', 'superseded')->count());
            $this->assertSame(0, $order->revisions()->where('status', 'draft')->count());
            $this->assertSame(2, OperationalAuthorization::query()->count());
        } finally {
            $context->clear();
            $member->user->update(['disabled_at' => now()]);
            $tenant->update(['status' => TenantStatus::Inactive]);
        }
    }

    private function revisionWorkers(Tenant $tenant, TenantMembership $member, int $orderId, string $mode, array $keys, int $revisionId = 0, string $fingerprint = ''): array
    {
        $processes = [];
        try {
            DB::beginTransaction();
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            foreach ($keys as $key) {
                $process = new Process([PHP_BINARY, base_path('tests/Fixtures/work-order-revision-worker.php'), $tenant->slug, (string) $member->user_id, (string) $orderId, $mode, $key, (string) $revisionId, $fingerprint], base_path(), ['APP_ENV' => 'testing'], timeout: 30);
                $process->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 15;
            do {
                $ready = collect($processes)->every(fn (Process $process) => str_contains($process->getOutput(), 'READY:'));
                if (! $ready) {
                    usleep(50000);
                }
            } while (! $ready && microtime(true) < $deadline);
            $this->assertTrue($ready, 'Workers did not reach lock barrier.');
            DB::commit();
            $results = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                $this->assertMatchesRegularExpression('/RESULT:\{.+\}/', $process->getOutput());
                preg_match('/RESULT:(\{.+\})/', $process->getOutput(), $matches);
                $results[] = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
            }
            $this->assertCount(count($keys), array_unique(array_column($results, 'connection')));

            return $results;
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
        }
    }
}
