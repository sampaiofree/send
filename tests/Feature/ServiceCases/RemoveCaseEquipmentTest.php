<?php

namespace Tests\Feature\ServiceCases;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Custody\RecordAssetCustody;
use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\Proposals\IssueProposalRevision;
use App\Actions\Proposals\RecordProposalDecision;
use App\Actions\Proposals\SaveProposalDraft;
use App\Actions\ServiceCases\IdentifyCaseEquipment;
use App\Actions\ServiceCases\ItemEquipment;
use App\Actions\ServiceCases\RemoveCaseEquipment;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Enums\AssetCustodyEventType;
use App\Enums\PermissionKey as Key;
use App\Models\ActivityLog;
use App\Models\Asset;
use App\Models\CaseEquipment;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\ServiceCaseAsset;
use App\Models\ServiceItemAsset;
use App\Models\TenantMembership;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Documents\PdfRenderer;
use App\Services\ServiceCases\CaseHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\AssetFixture;
use Tests\Fixtures\WorkOrderFixture;

class RemoveCaseEquipmentTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private RemoveCaseEquipment $remove;

    private Asset $asset;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = $member = TenantMembership::factory()->create();
        $member->tenant->service_case_format = ['initial_counter' => 1, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1];
        $member->tenant->save();
        $this->activate($member);
        $this->roleFor($member, Key::CustomersManage, Key::AssetTypesManage, Key::CustomerRequestsView, Key::CustomerRequestsManage, Key::CustodyRecord, Key::ProposalsManage);
        $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Laboratório de teste', 'new_locations' => [['name' => 'Oficina', 'type' => 'site']]]);
        $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Termômetro', 'active' => true, 'fields' => []]);
        $this->asset = AssetFixture::existing(['customer_id' => $customer->id, 'asset_type_id' => $type->id]);
        $this->service = Service::factory()->create(['active' => true, 'commercial_description' => 'Calibração de teste', 'default_classification' => 'non_accredited', 'execution_modes' => 'laboratory']);
        $this->service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $this->remove = app(RemoveCaseEquipment::class);
    }

    private function open(array $items = []): ServiceCase
    {
        $request = app(ManageCustomerRequests::class)->save($this->member->user, [
            'customer_id' => $this->asset->customer_id, 'items' => $items,
        ]);

        return ServiceCase::whereCustomerRequestId($request->id)->sole();
    }

    private function identify(ServiceCase $case): void
    {
        app(IdentifyCaseEquipment::class)->execute($this->member->user, $case, [$this->asset->id]);
    }

    private function preview(ServiceCase $case): array
    {
        return $this->remove->preview($this->member->user, $case, $this->asset->id);
    }

    private function rejected(ServiceCase $case, string $fingerprint): void
    {
        try {
            $this->remove->execute($this->member->user, $case, $this->asset->id, $fingerprint);
            $this->fail('Removal should have been refused.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('equipment', $error->errors());
        }
    }

    public function test_combined_removal_preserves_service_values_other_equipment_history_and_later_identification(): void
    {
        $data = ['manufacturer' => 'Fabricante de teste'];
        $case = $this->open([
            ['service_id' => $this->service->id, 'asset_id' => $this->asset->id, 'asset_type_version_id' => $this->asset->asset_type_version_id,
                'quantity' => 1, 'negotiated_price' => '52.10', 'calibration_points' => '0 e 10 °C', 'notes' => 'Manual', 'equipment_data' => $data],
            ['service_id' => $this->service->id, 'quantity' => 2, 'asset_type_id' => $this->asset->asset_type_id,
                'asset_type_version_id' => $this->asset->asset_type_version_id, 'equipment_data' => $data],
        ]);
        $request = $case->customerRequest;
        [$direct, $multiple] = $request->items;
        $other = AssetFixture::existing($this->asset->only('customer_id', 'asset_type_id'));
        $this->identify($case);
        $first = ServiceCaseAsset::sole();
        $stale = $this->preview($case);
        $this->assertSame(1, $stale['count']);
        app(AuthorizationTransaction::class)->run(fn () => ItemEquipment::add($multiple, [$this->asset->id, $other->id]));
        $this->rejected($case, $stale['fingerprint']);
        $this->assertSame(2, $multiple->equipmentLinks()->count());
        $this->assertSame($this->asset->id, $direct->fresh()->asset_id);
        $plan = $this->preview($case);
        $this->assertNull($plan['blocked']);
        $this->assertSame(2, $plan['count']);
        $this->remove->execute($this->member->user, $case, $this->asset->id, $plan['fingerprint']);
        $this->assertSame(2, $request->refresh()->version);
        $this->assertSame($direct->only(['service_id', 'quantity', 'negotiated_price', 'calibration_points', 'notes']), $direct->fresh()->only(['service_id', 'quantity', 'negotiated_price', 'calibration_points', 'notes']));
        $this->assertSame([null, null, null, null], array_values($direct->refresh()->only('asset_id', 'equipment_label', 'equipment_data', 'asset_type_version_id')));
        $this->assertSame($data, $multiple->fresh()->equipment_data);
        $this->assertSame($other->id, $multiple->equipmentLinks()->sole()->asset_id);
        $this->assertSame($this->member->user_id, ServiceItemAsset::whereAssetId($this->asset->id)->sole()->removed_by);
        $this->assertSame($other->id, CaseEquipment::forCase($case, $request, $request)->sole()->id);
        $this->assertNotNull($first->refresh()->removed_at);
        $this->assertSame($this->member->id, $first->removed_by_membership_id);
        $log = ActivityLog::whereTenantId($case->tenant_id)->where('action', 'service_case.equipment_removed')->sole();
        $this->assertSame($this->member->id, $log->actor_membership_id);
        $this->assertSame([$direct->id, $multiple->id], array_column($log->before_data['items'], 'item_id'));
        $this->actingAs($this->member->user);
        $this->assertContains($this->asset->internal_code.' · 2 vínculos de serviço removidos',
            CaseHistory::events($case, $request, null, null)->pluck(3));
        $this->identify($case);
        $this->identify($case);
        $this->assertSame(2, ServiceCaseAsset::count());
        $this->assertNotSame($first->id, ServiceCaseAsset::active()->sole()->id);
        $this->rejected($case, $plan['fingerprint']);
        $this->assertSame(2, CaseEquipment::forCase($case, $request, $request)->count());
    }

    public function test_direct_draft_selection_without_separate_identification_is_removable_only_by_its_editor(): void
    {
        $case = $this->open([['asset_id' => $this->asset->id, 'quantity' => 1, 'description' => 'Analisar instrumento']]);
        $plan = $this->preview($case);
        $operator = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($operator);
        $this->roleFor($operator, Key::CustomerRequestsView, Key::CustodyRecord);
        $this->assertNotNull($this->remove->preview($operator->user, $case, $this->asset->id)['blocked']);
        try {
            $this->remove->execute($operator->user, $case, $this->asset->id, $plan['fingerprint']);
            $this->fail('Custody alone cannot edit a draft.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('equipment', $error->errors());
        }
        $this->activate($this->member);
        $this->remove->execute($this->member->user, $case, $this->asset->id, $plan['fingerprint']);
        $this->assertNull($case->customerRequest->items->sole()->asset_id);
        $this->assertSame('Analisar instrumento', $case->customerRequest->items->sole()->description);
        $this->assertFalse(CaseEquipment::forCase($case, $case->customerRequest, $case->customerRequest)->exists());
    }

    public function test_receipt_even_after_return_prevents_removal_and_other_cases_stay_independent(): void
    {
        $case = $this->open();
        $this->identify($case);
        $other = $this->open();
        $this->identify($other);
        $plan = $this->preview($case);
        foreach ([AssetCustodyEventType::Received, AssetCustodyEventType::Returned] as $event) {
            app(RecordAssetCustody::class)->execute($this->member->user, $case->customerRequest, (string) Str::uuid(), $event, [
                'asset_ids' => [$this->asset->id], 'occurred_at' => '2025-01-02 10:00:00',
            ]);
            $this->assertNotNull($this->preview($case)['blocked']);
            $this->rejected($case, $plan['fingerprint']);
        }
        $this->remove->execute($this->member->user, $other, $this->asset->id, $this->preview($other)['fingerprint']);
        $this->assertSame($case->id, ServiceCaseAsset::active()->sole()->service_case_id);
        $this->assertSame(2, $case->customerRequest->custodyEvents()->count());
        $this->assertNotNull($this->asset->fresh());
    }

    public function test_closed_case_preserves_its_identification_after_a_pending_confirmation(): void
    {
        $case = $this->open();
        $this->identify($case);
        $plan = $this->preview($case);
        DB::table('service_cases')->where('tenant_id', $case->tenant_id)->where('id', $case->id)->update([
            'legacy_status' => 'cancelled', 'closed_at' => now(), 'closed_by_membership_id' => $this->member->id, 'closure_reason' => 'Teste',
        ]);
        $this->assertNotNull($this->preview($case)['blocked']);
        $this->rejected($case, $plan['fingerprint']);
        $this->assertSame($this->asset->id, ServiceCaseAsset::active()->sole()->asset_id);
    }

    public function test_another_tenant_or_viewer_cannot_remove_an_identification(): void
    {
        $case = $this->open();
        $this->identify($case);
        $plan = $this->preview($case);
        $viewer = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($viewer);
        $this->roleFor($viewer, Key::CustomerRequestsView);
        $this->assertDenied(fn () => $this->remove->execute($viewer->user, $case, $this->asset->id, $plan['fingerprint']));
        $outside = TenantMembership::factory()->create();
        $this->activate($outside);
        $this->assertDenied(fn () => $this->remove->execute($outside->user, $case, $this->asset->id, $plan['fingerprint']));
        $this->activate($this->member);
        $this->assertNull(ServiceCaseAsset::sole()->removed_at);
    }

    public function test_removing_from_working_proposal_keeps_the_submitted_request_and_its_equipment_data(): void
    {
        $this->roleFor($this->member, Key::CustomerRequestsConvert);
        $actor = $this->member->user;
        $contact = $this->asset->customer->contacts()->create(['name' => 'Solicitante de teste']);
        $requests = app(ManageCustomerRequests::class);
        $request = $requests->save($actor, [
            'customer_id' => $this->asset->customer_id, 'customer_contact_id' => $contact->id,
            'items' => [['service_id' => $this->service->id, 'asset_id' => $this->asset->id, 'quantity' => 1,
                'equipment_data' => ['model' => 'T-001'], 'asset_type_version_id' => $this->asset->asset_type_version_id]],
        ]);
        $case = ServiceCase::whereCustomerRequestId($request->id)->sole();
        $this->identify($case);
        $request = $requests->submit($actor, $request, $request->version);
        $this->assertNotNull($this->preview($case)['blocked']);
        $proposal = app(ConvertCustomerRequest::class)->start($actor, $case);
        $this->remove->execute($actor, $case, $this->asset->id, $this->preview($case)['fingerprint']);
        $this->assertNull($proposal->refresh()->draftRevision->items->sole()->asset_id);
        $original = $request->refresh()->items->sole();
        $this->assertSame($this->asset->id, $original->asset_id);
        $this->assertSame(['model' => 'T-001'], $original->equipment_data);
        $this->assertFalse(CaseEquipment::forCase($case->refresh(), $request, $proposal->draftRevision)->exists());
    }

    public function test_approval_preserves_the_approved_equipment_without_receipt(): void
    {
        Storage::fake('private');
        config(['filesystems.private_disk' => 'private']);
        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, 'FICTICIO');
        $this->mock(PdfRenderer::class, fn ($mock) => $mock->shouldReceive('renderProposal')->andReturn($pdf->Output('S')));
        $this->roleFor($this->member, Key::ProposalsRecordDecision, Key::WorkOrdersManage);
        $actor = $this->member->user;
        $proposal = $this->proposal();
        $case = ServiceCase::whereProposalId($proposal->id)->sole();
        $this->identify($case);
        $preview = $this->preview($case);
        app(IssueProposalRevision::class)->execute($actor, $proposal, $proposal->draftRevision->id, $proposal->fingerprint());
        $revision = $proposal->refresh()->currentRevision;
        app(RecordProposalDecision::class)->execute($actor, $proposal, $revision->id, $revision->content_hash, [
            'decision' => 'approved', 'decided_at' => now($this->member->tenant->timezone)->format('Y-m-d H:i:s'),
            'method' => 'email', 'authorized_by_name' => 'Cliente fictício', 'reference' => 'ACEITE',
        ]);
        $this->assertStringContainsString('proposta aprovada', $this->preview($case)['blocked']);
        $this->rejected($case, $preview['fingerprint']);
        $this->assertSame($this->asset->id, $revision->fresh()->items->sole()->asset_id);
        $this->assertNull(ServiceCaseAsset::sole()->removed_at);
    }

    public function test_execution_in_the_field_blocks_removal_without_any_receipt(): void
    {
        $this->roleFor($this->member, Key::WorkOrdersManage, Key::WorkOrdersRelease, Key::ExecutionsRecord);
        $actor = $this->member->user;
        $location = $this->asset->customer->locations()->sole();
        $field = Service::factory()->create(['active' => true, 'execution_modes' => 'field', 'requires_asset' => true]);
        $field->assetTypeLinks()->create(['asset_type_id' => $this->asset->asset_type_id]);
        $order = WorkOrderFixture::accepted($actor, [
            'customer_id' => $this->asset->customer_id, 'direct_reason' => 'Teste', 'scope' => 'Calibração',
            'coordinator_membership_id' => $this->member->id, 'default_location_id' => $location->id,
            'items' => [['service_id' => $field->id, 'asset_type_id' => $this->asset->asset_type_id, 'quantity' => '1', 'planned_mode' => 'field']],
        ]);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint());
        $case = ServiceCase::whereWorkOrderId($order->id)->sole();
        $this->identify($case);
        $plan = $this->preview($case);
        $this->assertNull($plan['blocked']);
        app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), [
            'mode' => 'field', 'customer_location_id' => $location->id, 'service_id' => $field->id,
            'quantity' => '1', 'status' => 'performed', 'performed_on' => '2025-01-03', 'asset_id' => $this->asset->id,
            'technical' => ['results' => '10,00 °C'],
        ]);
        $this->assertSame(0, $order->custodyEvents()->count());
        $this->assertStringContainsString('execução', $this->preview($case)['blocked']);
        $this->rejected($case, $plan['fingerprint']);
        $this->assertNull(ServiceCaseAsset::sole()->removed_at);
    }

    private function proposal(): Proposal
    {
        return app(SaveProposalDraft::class)->execute($this->member->user, [
            'registration_key' => (string) Str::uuid(), 'customer_id' => $this->asset->customer_id, 'model_type' => 'commercial',
            'issue_date' => today()->toDateString(), 'valid_until' => today()->addMonth()->toDateString(),
            'technical_scope' => 'Calibração', 'general_conditions' => 'Entrega', 'payment_terms' => '30 dias', 'delivery_terms' => '5 dias',
            'items' => [['service_id' => $this->service->id, 'asset_id' => $this->asset->id, 'quantity' => '1', 'unit_price' => '85.00', 'discount' => '5.00', 'planned_mode' => 'laboratory']],
        ]);
    }

    public function test_draft_proposal_removal_keeps_its_terms_and_invalidates_stale_edits(): void
    {
        $proposal = $this->proposal();
        $case = ServiceCase::whereProposalId($proposal->id)->sole();
        $previous = $proposal->fingerprint();
        $this->remove->execute($this->member->user, $case, $this->asset->id, $this->preview($case)['fingerprint']);
        $this->assertNotSame($previous, $proposal->refresh()->fingerprint());
        $item = $proposal->draftRevision->items->sole();
        $this->assertNull($item->asset_id);
        $this->assertSame('80.00', $item->line_total);
        $this->assertSame('80.00', $proposal->draftRevision->grand_total);
    }
}
