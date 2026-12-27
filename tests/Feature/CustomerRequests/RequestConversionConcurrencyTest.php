<?php

namespace Tests\Feature\CustomerRequests;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Proposals\IssueProposalRevision;
use App\Enums\PermissionKey;
use App\Enums\TenantStatus;
use App\Models\AssetCustodyEvent;
use App\Models\CommunicationBatch;
use App\Models\CustodyReceipt;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\DocumentNumber;
use App\Models\Permission;
use App\Models\Proposal;
use App\Models\ProposalShareLink;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Models\WorkOrder;
use App\Services\Documents\PdfRenderer;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Fixtures\AssetFixture;
use Tests\TestCase;

class RequestConversionConcurrencyTest extends TestCase
{
    public function test_concurrent_receipts_conversions_and_acceptances_keep_one_physical_entry_and_order(): void
    {
        // Committed test-only fixture so independent processes can see it.
        // The isolated tenant is deactivated at the end, preserving the audit trail.
        $this->seed(PermissionSeeder::class);
        $tenant = Tenant::factory()->create(['slug' => 'test-requests-'.Str::lower(Str::random(20)), 'legal_name' => 'Concorrência Fictícia DEV-029A']);
        $member = TenantMembership::factory()->for($tenant)->create();
        $context = app(TenantContext::class);
        $context->activate($member->user, $tenant);
        $role = Role::factory()->create();
        foreach ([PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert, PermissionKey::ProposalsManage, PermissionKey::ProposalsShare, PermissionKey::ProposalsRecordDecision, PermissionKey::WorkOrdersManage, PermissionKey::AssetsManage, PermissionKey::AssetTypesManage, PermissionKey::CustodyRecord] as $key) {
            RolePermission::query()->create(['role_id' => $role->id, 'permission_id' => Permission::query()->where('key', $key->value)->sole()->id]);
        }
        TenantUserRole::query()->create(['role_id' => $role->id, 'tenant_user_id' => $member->id]);
        $customer = new Customer(['person_type' => 'company', 'legal_name' => 'Cliente fictício']);
        $customer->internal_code = 'CLI-DEMO';
        $customer->save();
        $service = Service::factory()->create(['requires_asset' => false, 'active' => true, 'compatibility_mode' => 'all', 'execution_modes' => 'field', 'default_classification' => 'non_accredited']);
        $service->classificationPrices()->create(['classification' => 'non_accredited', 'suggested_price' => '7.00']);
        $requests = app(ManageCustomerRequests::class);
        $request = $requests->save($member->user, ['customer_id' => $customer->id, 'items' => [['service_id' => $service->id, 'quantity' => 2]]]);
        $requests->submit($member->user, $request, 1);
        try {
            $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Instrumento fictício', 'active' => true, 'fields' => []]);
            $asset = AssetFixture::existing(['customer_id' => $customer->id, 'asset_type_id' => $type->id, 'status' => 'active']);
            $this->assertEqualsCanonicalizing(['created', 'rejected'], $this->race($tenant, $member, $request->id, 'receipt', (string) $asset->id));
            $this->assertSame(1, AssetCustodyEvent::count());
            $this->assertEqualsCanonicalizing(['created', 'rejected'], $this->race($tenant, $member, $request->id, 'convert'));
            $this->assertSame(Proposal::sole()->id, $request->proposals()->sole()->id);
            $this->assertSame(1, DB::table('activity_logs')->where('tenant_id', $tenant->id)->where('action', 'customer_request.converted')->count());
            $this->assertSame(0, WorkOrder::count() + DocumentNumber::count());

            config(['filesystems.disks.private.root' => storage_path('framework/testing/'.$tenant->slug)]);
            $pdf = new \FPDF;
            $pdf->AddPage();
            $this->mock(PdfRenderer::class, fn ($mock) => $mock->shouldReceive('renderProposal')->andReturn($pdf->Output('S')));
            $proposal = Proposal::sole();
            app(IssueProposalRevision::class)->execute($member->user, $proposal, $proposal->draftRevision->id, $proposal->fingerprint());
            $links = $this->race($tenant, $member, $request->id, 'copy');
            $this->assertSame($links[0], $links[1]);
            $this->assertSame(1, ProposalShareLink::count());
            $this->assertSame(0, CommunicationBatch::count());
            $time = now($tenant->timezone)->format('Y-m-d H:i:s');
            $this->assertSame(['approved', 'approved'], $this->race($tenant, $member, $request->id, 'approve', $time));
            $order = WorkOrder::sole();
            $this->assertSame(1, $order->commercialAcceptances()->count());
            $this->assertSame('awaiting_opening', $order->operational_status->value);
            $this->assertEqualsCanonicalizing(['opened', 'rejected'], $this->race($tenant, $member, $request->id, 'open'));
            $this->assertSame($member->id, $order->refresh()->planning_started_by_membership_id);
            $this->assertSame(1, DB::table('activity_logs')->where('tenant_id', $tenant->id)->where('action', 'work_order.planning_started')->count());
            $this->assertSame(AssetCustodyEvent::sole()->id, $order->custodyEvents()->sole()->id);

            $this->assertEqualsCanonicalizing(['created', 'rejected'], $this->race($tenant, $member, $request->id, 'generate', (string) Str::uuid()));
            $this->assertSame(2, CustomerRequest::count());
            $this->assertSame(2, Proposal::count());
            $this->assertSame(1, WorkOrder::count());
            $tenant->service_case_format = ['initial_counter' => 100, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1];
            $tenant->save();
            $this->assertEqualsCanonicalizing(['100', '101'], $this->race($tenant, $member, $request->id, 'case'));
            $this->assertSame(['102', '102'], $this->race($tenant, $member, $request->id, 'replay', (string) Str::uuid()));
            $case = ServiceCase::create([
                'customer_request_id' => $request->id, 'proposal_id' => $request->proposals()->sole()->id, 'work_order_id' => $order->id,
                'customer_id' => $customer->id, 'owner_id' => $member->id, 'display_number' => 'RECIBO-TESTE',
                'normalized_number' => 'RECIBOTESTE', 'origin_key' => 'customer_request_id:'.$request->id,
            ]);
            $entry = AssetCustodyEvent::sole();
            $this->assertEqualsCanonicalizing(['issued', 'rejected'], $this->race($tenant, $member, $request->id, 'receipt-document', (string) $entry->id));
            $receipt = CustodyReceipt::sole();
            $this->assertSame($case->id, $receipt->service_case_id);
            $this->assertNotNull($receipt->stored_file_id);
            $this->assertSame(1, DB::table('custody_receipt_entries')->where('tenant_id', $tenant->id)->count());
        } finally {
            $context->clear();
            $member->user->update(['disabled_at' => now()]);
            $tenant->update(['status' => TenantStatus::Inactive]);
        }
    }

    private function race(Tenant $tenant, TenantMembership $member, int $requestId, string $operation, string $value = ''): array
    {
        $processes = [];
        try {
            DB::beginTransaction();
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            for ($i = 0; $i < 2; $i++) {
                $process = new Process([
                    PHP_BINARY, base_path('tests/Fixtures/request-conversion-worker.php'), $tenant->slug,
                    (string) $member->user_id, (string) $requestId, $operation, $value,
                ], base_path(), ['APP_ENV' => 'testing'], timeout: 30);
                $process->start();
                $processes[] = $process;
            }

            // Workers establish their separate DB connections before the lock
            // is released. None can finish the operation while it is held.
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

            return array_column($results, 'outcome');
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
