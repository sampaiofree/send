<?php

namespace Tests\Feature\Proposals;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Company\UpdateCompanySettings;
use App\Actions\Custody\RecordAssetCustody;
use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Proposals\CreateProposalRevision;
use App\Actions\Proposals\IssueProposalRevision;
use App\Actions\Proposals\LinkProposalDraft;
use App\Actions\Proposals\RecordProposalDecision;
use App\Actions\Proposals\SaveProposalDraft;
use App\Actions\WorkOrders\ApplyCommercialAcceptance;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Actions\WorkOrders\ReleaseWorkOrderRevision;
use App\Actions\WorkOrders\SaveDirectWorkOrder;
use App\Enums\AssetCustodyEventType;
use App\Enums\PermissionKey;
use App\Filament\Resources\WorkOrderResource\Pages\ServiceExecutionItemPage;
use App\Models\Proposal;
use App\Models\ProposalDecision;
use App\Models\Service;
use App\Models\TenantMembership;
use App\Models\WorkOrder;
use App\Services\Documents\PdfRenderer;
use App\Services\Executions\WorkOrderRevisionDiff;
use App\Services\Proposals\ProposalSnapshot;
use App\Services\WorkOrders\CommercialPolicy;
use App\Services\WorkOrders\ProposalOperationalPlan;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;

class CommercialIntegrationTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private array $data;

    private string $bytes;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        config(['filesystems.private_disk' => 'private']);
        $this->member = $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::ProposalsManage, PermissionKey::ProposalsRecordDecision, PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease, PermissionKey::WorkOrdersRevise, PermissionKey::WorkOrdersReconcile, PermissionKey::CustodyRecord, PermissionKey::ExecutionsRecord, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::AssetsManage, PermissionKey::CompanyManage);
        $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente fictício CT-03', 'new_locations' => [['name' => 'Local fictício', 'type' => 'site']]]);
        $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Manômetro fictício CT-03', 'active' => true, 'fields' => []]);
        $service = Service::factory()->create(['active' => true, 'execution_modes' => 'laboratory', 'commercial_description' => 'Calibração fictícia']);
        $service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $this->data = [
            'registration_key' => (string) Str::uuid(), 'customer_id' => $customer->id, 'model_type' => 'commercial',
            'issue_date' => now($member->tenant->timezone)->toDateString(), 'valid_until' => now($member->tenant->timezone)->addDays(30)->toDateString(),
            'technical_scope' => 'Calibração de manômetros', 'payment_terms' => '30 dias', 'delivery_terms' => '5 dias úteis',
            'items' => [['service_id' => $service->id, 'asset_type_id' => $type->id, 'quantity' => '20', 'unit_price' => '165.50', 'discount' => '100.00', 'planned_mode' => 'laboratory']],
        ];
        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, 'FICTICIO CT03');
        $this->bytes = $pdf->Output('S');
        $this->mock(PdfRenderer::class, fn ($mock) => $mock->shouldReceive('renderProposal')->andReturn($this->bytes));
    }

    private function invalid(callable $operation, string $field): void
    {
        try {
            $operation();
            $this->fail('Invalid operation accepted.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey($field, $failure->errors());
        }
    }

    private function decisionData(string $decision = 'approved'): array
    {
        return ['decision' => $decision, 'decided_at' => now($this->member->tenant->timezone)->format('Y-m-d H:i:s'), 'method' => 'email', 'authorized_by_name' => 'Cliente fictício', 'reference' => 'CT03-ACEITE'];
    }

    private function issue(Proposal $proposal): Proposal
    {
        app(IssueProposalRevision::class)->execute($this->member->user, $proposal, $proposal->draftRevision->id, $proposal->fingerprint());

        return $proposal->refresh();
    }

    private function approve(Proposal $proposal, ?array $data = null, ?UploadedFile $evidence = null): ProposalDecision
    {
        $revision = $proposal->currentRevision;

        return app(RecordProposalDecision::class)->execute($this->member->user, $proposal, $revision->id, $revision->content_hash, $data ?? $this->decisionData(), $evidence);
    }

    private function revise(Proposal $proposal, array $changes, array $terms = []): Proposal
    {
        app(CreateProposalRevision::class)->execute($this->member->user, $proposal, $proposal->current_revision_id, 'Alteração fictícia da proposta');
        $proposal->refresh();
        $input = array_replace($proposal->draftData(), $terms);
        $input['items'][0] = array_replace($input['items'][0], $changes);

        return $this->issue(app(SaveProposalDraft::class)->execute($this->member->user, $input, $proposal, $proposal->fingerprint()));
    }

    public function test_only_commercial_acceptance_generates_the_order_for_a_converted_request(): void
    {
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert);
        $requests = app(ManageCustomerRequests::class);
        $request = $requests->save($actor, [
            'customer_id' => $this->data['customer_id'],
            'items' => [['quantity' => 20, 'description' => 'Lote com indicação instável']],
        ]);
        $requests->submit($actor, $request, 1);
        $proposal = app(ConvertCustomerRequest::class)->execute($actor, $request->id, $this->data);
        $this->assertNull($proposal->document_number_id);
        $proposal = $this->issue($proposal);
        $this->assertSame(0, WorkOrder::count());
        $data = $this->decisionData();
        $decision = $this->approve($proposal, $data);
        $this->assertSame($decision->id, $this->approve($proposal, $data)->id);
        $order = WorkOrder::sole();
        $this->assertSame($proposal->id, $order->source_proposal_id);
        $this->assertNull($order->customer_request);
        $this->assertNull($order->document_number_id);
        $this->assertSame('Lote com indicação instável', $request->refresh()->items->sole()->description);
    }

    public function test_policy_receipt_before_approval_draft_reuse_price_only_and_operational_revision(): void
    {
        $actor = $this->member->user;
        app(UpdateCompanySettings::class)->execute($actor, ['legal_name' => $this->member->tenant->legal_name, 'timezone' => $this->member->tenant->timezone, 'requires_approved_proposal' => true]);
        $this->assertTrue(app(CommercialPolicy::class)->requiresApprovedProposal());

        $order = app(SaveDirectWorkOrder::class)->execute($actor, [
            'customer_id' => $this->data['customer_id'], 'direct_reason' => 'Recebimento antes da autorização', 'customer_request' => 'Solicitação fictícia para calibração',
            'scope' => 'Recebimento preliminar', 'coordinator_membership_id' => $this->member->id, 'items' => [],
        ]);
        $asset = app(SaveAsset::class)->execute($actor, null, ['customer_id' => $order->customer_id, 'asset_type_id' => $this->data['items'][0]['asset_type_id'], 'status' => 'active']);
        app(RecordAssetCustody::class)->execute($actor, $order, (string) Str::uuid(), AssetCustodyEventType::Received, ['asset_ids' => [$asset->id], 'occurred_at' => '2025-01-03 09:00:00']);
        $this->assertSame(1, $order->custodyEvents()->count());
        $this->invalid(fn () => app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []), 'revision');

        $proposal = $this->issue(app(SaveProposalDraft::class)->execute($actor, $this->data));
        app(LinkProposalDraft::class)->execute($actor, $proposal, $order->id);
        $this->invalid(fn () => app(ReleaseWorkOrder::class)->execute($actor, $order->refresh(), $order->fingerprint(), []), 'revision');
        $data = $this->decisionData();
        $first = $this->approve($proposal, $data);
        $this->assertSame($first->id, $this->approve($proposal, $data)->id);
        $this->assertSame(1, WorkOrder::count());
        $this->assertSame($order->id, $proposal->refresh()->workOrder->id);
        $order->refresh();
        $this->assertSame('proposal', $order->origin);
        $this->assertSame('draft', $order->operational_status->value);
        $this->assertSame($first->proposal_revision_id, $order->source_proposal_revision_id);
        $this->assertSame(1, $order->custodyEvents()->count());
        $this->assertSame('Solicitação fictícia para calibração', $order->customer_request);
        $this->assertSame('20.000', $order->initialRevision->items()->sole()->quantity);
        $this->assertNotNull($order->initialRevision->items()->sole()->source_proposal_item_id);
        $this->assertStringNotContainsString('165.50', json_encode($order->planningData()));
        $open = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $this->assertSame('open', $open->operational_status->value);
        $this->assertSame('proposal_acceptance', $open->releasedRevision->authorizations()->sole()->kind);
        $this->assertNotSame($proposal->number->id, $open->number->id);
        $originalRevision = $open->current_released_revision_id;
        $numberId = $open->document_number_id;
        $source = $open->source_proposal_revision_id;

        $proposal = $this->revise($proposal, ['unit_price' => '170.00']);
        $second = $this->approve($proposal);
        $open->refresh();
        $this->assertSame(1, WorkOrder::count());
        $this->assertNull($open->draftRevision);
        $this->assertSame($originalRevision, $open->latestCommercialAcceptance->latestApplication->work_order_revision_id);
        $this->assertFalse($open->latestCommercialAcceptance->planning_changed);
        $this->assertNotSame($first->id, $second->id);

        $proposal = $this->revise($proposal, ['quantity' => '21']);
        $third = $this->approve($proposal);
        $open->refresh();
        $draft = $open->draftRevision;
        $this->assertNotNull($draft);
        $this->assertSame($originalRevision, $open->current_released_revision_id);
        $this->assertSame('20.000', $open->releasedRevision->items()->sole()->quantity);
        $this->assertSame('21.000', $draft->items()->sole()->quantity);
        $this->assertSame($third->id, $open->latestCommercialAcceptance->proposal_decision_id);
        $released = app(ReleaseWorkOrderRevision::class)->execute($actor, $open, $draft->id, $draft->fingerprint(), []);
        $this->assertSame($released->id, $open->refresh()->current_released_revision_id);
        $this->assertSame($source, $open->source_proposal_revision_id);
        $this->assertSame($numberId, $open->document_number_id);
        $this->assertSame(3, $open->commercialAcceptances()->count());
        $this->assertSame(1, WorkOrder::count());
    }

    public function test_acceptance_creates_one_draft_with_evidence_rejection_has_no_order_and_operators_cannot_read_price(): void
    {
        $proposal = $this->issue(app(SaveProposalDraft::class)->execute($this->member->user, $this->data));
        $data = $this->decisionData();
        unset($data['reference']);
        $this->invalid(fn () => $this->approve($proposal, $data), 'reference');
        $evidence = UploadedFile::fake()->createWithContent('pedido-ficticio.pdf', $this->bytes);
        $decision = $this->approve($proposal, $data, $evidence);
        $this->assertNotNull($decision->evidence_file_id);
        $this->assertSame($decision->id, $this->approve($proposal, $data, $evidence)->id);
        $order = $proposal->refresh()->workOrder;
        $this->assertSame('draft', $order->operational_status->value);
        $this->assertNull($order->document_number_id);
        $this->assertNull($order->coordinator_membership_id);
        $this->assertSame(1, WorkOrder::count());
        $this->invalid(fn () => $this->approve($proposal, $this->decisionData('rejected')), 'decision');

        $rejected = $this->issue(app(SaveProposalDraft::class)->execute($this->member->user, ['registration_key' => (string) Str::uuid()] + $this->data));
        $this->approve($rejected, $this->decisionData('rejected'));
        $this->assertSame('rejected', $rejected->refresh()->currentRevision->status);
        $this->assertNull($rejected->workOrder);
        $this->assertSame(1, WorkOrder::count());

        $operator = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($operator);
        $this->roleFor($operator, PermissionKey::WorkOrdersManage, PermissionKey::CustodyRecord);
        $this->assertTrue($operator->user->can('view', $order));
        $this->assertFalse($operator->user->can('view', $proposal));
        $this->assertFalse($operator->user->can('download', $decision->evidence));
        $this->assertDenied(fn () => app(RecordProposalDecision::class)->execute($operator->user, $rejected, $rejected->current_revision_id, $rejected->currentRevision->content_hash, $this->decisionData()));

        $acceptanceId = $order->latestCommercialAcceptance->id;
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::ProposalsManage, PermissionKey::ProposalsRecordDecision, PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRevise);
        $this->assertFalse($foreign->user->can('view', $proposal));
        $this->assertFalse($foreign->user->can('download', $decision->evidence));
        $this->assertDenied(fn () => app(RecordProposalDecision::class)->execute($foreign->user, $proposal, $decision->proposal_revision_id, $decision->content_hash, $data));
        $this->assertDenied(fn () => app(LinkProposalDraft::class)->execute($foreign->user, $proposal, $order->id));
        $this->assertDenied(fn () => app(ApplyCommercialAcceptance::class)->execute($foreign->user, $order, $acceptanceId));
    }

    public function test_commercial_acceptance_preserves_pending_planning_for_authorized_coordinator(): void
    {
        $proposal = $this->issue(app(SaveProposalDraft::class)->execute($this->member->user, $this->data));
        $this->approve($proposal);
        $order = $proposal->refresh()->workOrder;
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $order = app(SaveDirectWorkOrder::class)->execute($this->member->user, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($this->member->user, $order, $order->fingerprint(), []);
        $proposal = $this->revise($proposal, ['quantity' => '22']);
        $commercial = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($commercial);
        $this->roleFor($commercial, PermissionKey::ProposalsRecordDecision);
        $decision = app(RecordProposalDecision::class)->execute($commercial->user, $proposal, $proposal->current_revision_id, $proposal->currentRevision->content_hash, $this->decisionData());
        $order->refresh();
        $acceptance = $order->latestCommercialAcceptance;
        $this->assertSame($decision->id, $acceptance->proposal_decision_id);
        $this->assertNull($acceptance->latestApplication);
        $this->assertNull($order->draftRevision);
        $this->assertDenied(fn () => app(ApplyCommercialAcceptance::class)->execute($commercial->user, $order, $acceptance->id));
        $this->activate($this->member);
        $draft = app(ApplyCommercialAcceptance::class)->execute($this->member->user, $order, $acceptance->id);
        $this->assertSame('22.000', $draft->items()->sole()->quantity);
        $this->assertSame('20.000', $order->releasedRevision->items()->sole()->quantity);
        $this->assertSame($draft->id, app(ApplyCommercialAcceptance::class)->execute($this->member->user, $order, $acceptance->id)->id);
    }

    public function test_expired_acceptance_remains_unrecorded_and_does_not_create_order(): void
    {
        $this->data['valid_until'] = $this->data['issue_date'];
        $proposal = $this->issue(app(SaveProposalDraft::class)->execute($this->member->user, $this->data));
        $data = $this->decisionData();
        $this->travel(2)->days();
        try {
            $this->invalid(fn () => $this->approve($proposal, $data), 'decided_at');
            $this->assertSame(0, ProposalDecision::count());
            $this->assertSame(0, WorkOrder::count());
            $this->assertSame('expired', $proposal->currentRevision->displayStatus());
        } finally {
            $this->travelBack();
        }
    }

    public function test_only_the_selected_approved_instructions_reach_the_technician_and_livewire(): void
    {
        $actor = $this->member->user;
        $this->roleFor($this->member, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert);
        $requests = app(ManageCustomerRequests::class);
        $item = ['service_id' => $this->data['items'][0]['service_id'], 'asset_type_id' => $this->data['items'][0]['asset_type_id'], 'quantity' => 1, 'description' => 'Calibração de manômetro'];
        $request = $requests->save($actor, [
            'customer_id' => $this->data['customer_id'],
            'items' => [$item + ['tag' => 'MAN-001', 'measurement_range' => '0 a 100 bar', 'calibration_points' => '20, 40, 60, 80 e 100 bar',
                'execution_location' => 'Embarcação X', 'notes' => 'Realizar calibração antes de qualquer ajuste'], $item + ['tag' => 'MAN-002']],
        ]);
        $requests->submit($actor, $request, 1);
        $converter = app(ConvertCustomerRequest::class);
        $data = $converter->prepare($actor, $request->id);
        $instructions = "Faixa: 0 a 100 bar\nTAG: MAN-001\nPontos de calibração: 20, 40, 60, 80 e 100 bar\nLocal: Embarcação X\nRealizar calibração antes de qualquer ajuste";
        $this->assertSame($instructions, $data['items'][0]['technical_instructions']);
        $this->assertNull($data['items'][0]['notes']);
        $data['items'][0] = array_replace($data['items'][0], ['unit_price' => '350.00', 'discount' => '50.00', 'notes' => 'COMERCIAL-PRIVADO']);
        $data['items'][1]['unit_price'] = '200.00';
        $data['items'][1]['technical_instructions'] .= ' complementar';
        $data = array_replace($this->data, ['items' => $data['items'], 'payment_terms' => 'PAGAMENTO-PRIVADO', 'billing_instructions' => 'FATURA-PRIVADA']);
        $proposal = $this->issue($converter->execute($actor, $request->id, $data));
        $this->assertSame('MAN-002', $request->refresh()->items[1]->tag);
        $this->assertSame($instructions, $proposal->currentRevision->snapshot['items'][0]['technical_instructions']);
        $this->approve($proposal);
        $order = $proposal->refresh()->workOrder;
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $plan['items'][0]['technical_instructions'] = 'instrução forjada';
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        [$first, $second] = $order->releasedRevision->items;
        $this->assertSame($instructions, $first->planning_snapshot['technical_instructions']);
        $this->assertNull($first->notes);
        $this->assertSame('TAG: MAN-002 complementar', $second->technical_instructions);

        $tech = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($tech);
        $this->roleFor($tech, PermissionKey::ExecutionsRecord);
        $this->actingAs($tech->user);
        $this->assertFalse($tech->user->can('view', $proposal));
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($tech->tenant);
        $page = Livewire::test(ServiceExecutionItemPage::class, ['record' => $order->id, 'planned' => $first->id])
            ->assertSee($instructions)->assertDontSee('MAN-002');
        $private = ['unit_price', 'discount', 'suggested_price', '350.00', '350,00', '50.00', '50,00', 'COMERCIAL-PRIVADO', 'PAGAMENTO-PRIVADO', 'FATURA-PRIVADA'];
        foreach ($private as $value) {
            $this->assertStringNotContainsString($value, json_encode([$order->releasedRevision->snapshot, $page->html(), $page->snapshot], JSON_THROW_ON_ERROR));
        }
        $page->set('data.planned_item_id', $second->id)->assertSee('MAN-002 complementar')->assertDontSee('MAN-001');
        foreach ($private as $value) {
            $this->assertStringNotContainsString($value, json_encode([$page->effects, $page->snapshot], JSON_THROW_ON_ERROR));
        }
        $page->set('data.planned_item_id', null)->assertDontSee('MAN-002')->assertDontSee('Instruções técnicas');

        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::ExecutionsRecord);
        $this->actingAs($foreign->user);
        Filament::setTenant($foreign->tenant);
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $order->id, 'planned' => $first->id])->assertNotFound();
    }

    public function test_direct_proposal_revisions_separate_manual_notes_and_require_release_for_new_instructions(): void
    {
        $actor = $this->member->user;
        $this->data['items'][0]['technical_instructions'] = 'Faixa de 0 a 100 bar';
        $this->data['items'][] = array_replace($this->data['items'][0], ['technical_instructions' => 'Pontos 1 e 2']);
        $proposal = $this->issue(app(SaveProposalDraft::class)->execute($actor, $this->data));
        $this->approve($proposal);
        $order = $proposal->refresh()->workOrder;
        $plan = $order->planningData();
        $plan['coordinator_membership_id'] = $this->member->id;
        $plan['items'][0]['notes'] = 'Reservar bancada A';
        $plan['items'][1]['notes'] = 'Reservar bancada B';
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $proposal = $this->revise($proposal, ['technical_instructions' => 'Faixa de 0 a 200 bar']);
        $this->approve($proposal);
        $this->assertSame(['Reservar bancada A', 'Reservar bancada B'], $order->refresh()->initialRevision->items->pluck('notes')->all());
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []);
        $released = $order->releasedRevision;
        $original = $released->snapshot;
        $this->assertSame('Faixa de 0 a 200 bar', $original['items'][0]['technical_instructions']);
        $hash = $order->latestCommercialAcceptance->planning_hash;
        $proposal = $this->revise($proposal, ['unit_price' => '450.00', 'discount' => '0.00', 'notes' => 'Alteração comercial'], ['payment_terms' => '60 dias']);
        $this->approve($proposal);
        $this->assertSame($hash, $order->refresh()->latestCommercialAcceptance->planning_hash);
        $this->assertNull($order->draftRevision);
        $this->assertTrue(ProposalOperationalPlan::matches($released, $proposal->currentRevision));

        $proposal = $this->revise($proposal, ['technical_instructions' => 'Faixa de 0 a 200 bar. Pontos 50 e 100']);
        $this->approve($proposal);
        $draft = $order->refresh()->draftRevision;
        $this->assertNotSame($hash, $order->latestCommercialAcceptance->planning_hash);
        $this->assertFalse(ProposalOperationalPlan::matches($released, $proposal->currentRevision));
        $this->assertTrue(ProposalOperationalPlan::matches($draft, $proposal->currentRevision));
        $this->assertSame($released->id, $order->current_released_revision_id);
        $this->assertSame($original, $released->refresh()->snapshot);
        $diff = app(WorkOrderRevisionDiff::class)->compare($original, $draft->preview_snapshot);
        $this->assertSame('Instruções técnicas', $diff['items'][0]['changes'][0]['field']);
        $new = app(ReleaseWorkOrderRevision::class)->execute($actor, $order, $draft->id, $draft->fingerprint(), []);
        $this->assertSame(['Reservar bancada A', 'Reservar bancada B'], array_column($new->snapshot['items'], 'notes'));
        $this->assertSame(['Faixa de 0 a 200 bar. Pontos 50 e 100', 'Pontos 1 e 2'], array_column($new->snapshot['items'], 'technical_instructions'));
        $this->assertSame($original, $released->refresh()->snapshot);
    }

    public function test_ambiguous_manual_notes_keep_the_acceptance_pending_until_reviewed(): void
    {
        $actor = $this->member->user;
        $line = $this->data['items'][0];
        $order = app(SaveDirectWorkOrder::class)->execute($actor, [
            'customer_id' => $this->data['customer_id'], 'direct_reason' => 'Recebimento antecipado',
            'coordinator_membership_id' => $this->member->id, 'scope' => 'Calibração',
            'items' => [$line + ['notes' => 'Bancada reservada', 'technical_instructions' => 'Não autorizada']],
        ]);
        $this->assertNull($order->initialRevision->items->sole()->technical_instructions);
        $this->data['items'] = [$line + ['technical_instructions' => 'TAG A'], $line + ['technical_instructions' => 'TAG B']];
        $proposal = $this->issue(app(SaveProposalDraft::class)->execute($actor, $this->data));
        app(LinkProposalDraft::class)->execute($actor, $proposal, $order->id);
        $this->approve($proposal);
        $acceptance = $order->refresh()->latestCommercialAcceptance;
        $this->assertNull($acceptance->latestApplication);
        $this->assertSame('Bancada reservada', $order->initialRevision->items->sole()->notes);
        $this->invalid(fn () => app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), []), 'revision');
        $this->invalid(fn () => app(ApplyCommercialAcceptance::class)->execute($actor, $order, $acceptance->id), 'acceptance');
        $plan = $order->planningData();
        $plan['notes'] = $plan['items'][0]['notes'];
        $plan['items'][0]['notes'] = null;
        $order = app(SaveDirectWorkOrder::class)->execute($actor, $plan, $order, $order->fingerprint());
        $applied = app(ApplyCommercialAcceptance::class)->execute($actor, $order, $acceptance->id);
        $this->assertSame('Bancada reservada', $applied->notes);
        $this->assertSame(['TAG A', 'TAG B'], $applied->items->pluck('technical_instructions')->all());
    }

    public function test_legacy_templates_hashes_and_commercial_notes_are_preserved_without_reclassification(): void
    {
        $this->assertSame('c9eba41621edab17f3b888eadf652c5af117f917bfb7bea408b5f51695623506', ProposalSnapshot::templateChecksum('pdf.proposal-technical-v1'));
        $this->assertSame('6720646d831d8045d357fcefb8656f5438bce84e0f6a08b83e01dfa5cac76463', ProposalSnapshot::templateChecksum('pdf.proposal-commercial-v1'));
        $this->data['items'][0]['notes'] = 'Condição antiga R$ 12,34';
        $proposal = $this->issue(app(SaveProposalDraft::class)->execute($this->member->user, $this->data));
        $this->approve($proposal);
        $order = $proposal->refresh()->workOrder;
        $legacy = clone $proposal->currentRevision;
        $snapshot = $legacy->snapshot;
        unset($snapshot['items'][0]['technical_instructions']);
        $legacy->snapshot = $snapshot;
        $oldPlan = ProposalOperationalPlan::from($legacy);
        unset($oldPlan['purchase_order_reference'], $oldPlan['items'][0]['source_proposal_item_id'], $oldPlan['items'][0]['classification_hint'], $oldPlan['items'][0]['technical_instructions']);
        $this->assertSame(ProposalSnapshot::hash($oldPlan), ProposalOperationalPlan::hash($legacy));
        $this->assertSame($order->latestCommercialAcceptance->planning_hash, ProposalOperationalPlan::hash($legacy));
        $this->assertTrue(ProposalOperationalPlan::matches($order->initialRevision, $legacy));
        $this->assertNull($order->initialRevision->items->sole()->technical_instructions);
        $this->assertStringNotContainsString('Condição antiga', json_encode($order->planningData(), JSON_UNESCAPED_UNICODE));
    }
}
