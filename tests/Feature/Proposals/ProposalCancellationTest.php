<?php

namespace Tests\Feature\Proposals;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Authorization\SwitchActingMode;
use App\Actions\Custody\RecordAssetCustody;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Platform\DefineTenantOwner;
use App\Actions\Proposals\CancelProposal;
use App\Actions\Proposals\CreateProposalRevision;
use App\Actions\Proposals\IssueProposalRevision;
use App\Actions\Proposals\RecordProposalDecision;
use App\Actions\Proposals\SaveProposalDraft;
use App\Actions\Proposals\SendProposal;
use App\Actions\Proposals\ShareProposal;
use App\Enums\AssetCustodyEventType;
use App\Enums\DeliveryStatus;
use App\Enums\PermissionKey;
use App\Jobs\DeliverProposal;
use App\Models\ActivityLog;
use App\Models\CommunicationDelivery;
use App\Models\Proposal;
use App\Models\ProposalRevision;
use App\Models\ProposalShareLink;
use App\Models\Service;
use App\Models\TenantIntegration;
use App\Models\TenantMembership;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Documents\PdfRenderer;
use App\Services\Proposals\ProposalRecipients;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Authorization\AuthorizationTestCase;
use Tests\Fixtures\AssetFixture;

class ProposalCancellationTest extends AuthorizationTestCase
{
    use CreatesProposalFromRequest;

    private TenantMembership $member;

    private array $data;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        config(['filesystems.private_disk' => 'private', 'services.proposal_origin' => 'https://localhost']);
        Queue::fake([DeliverProposal::class]);
        $this->member = $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert,
            PermissionKey::ProposalsManage, PermissionKey::ProposalsRecordDecision, PermissionKey::ProposalsShare, PermissionKey::ProposalsDeliveryHistory,
            PermissionKey::CustodyRecord, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::AssetsManage);
        $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente fictício', 'new_locations' => [['name' => 'Local fictício', 'type' => 'site']]]);
        $contact = app(ManageCustomers::class)->saveContact($member->user, $customer, null, ['name' => 'Ana', 'email' => 'ana@example.com']);
        $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Manômetro fictício', 'active' => true, 'fields' => []]);
        $service = Service::factory()->create(['default_classification' => 'non_accredited', 'active' => true, 'execution_modes' => 'laboratory', 'commercial_description' => 'Calibração fictícia']);
        $service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $this->data = [
            'registration_key' => (string) Str::uuid(), 'customer_id' => $customer->id, 'customer_contact_id' => $contact->id, 'model_type' => 'commercial',
            'issue_date' => now($member->tenant->timezone)->toDateString(), 'valid_until' => now($member->tenant->timezone)->addDays(30)->toDateString(),
            'technical_scope' => 'Calibração de manômetros', 'general_conditions' => 'Agendar a entrega.', 'payment_terms' => '30 dias', 'delivery_terms' => '5 dias úteis',
            'items' => [['service_id' => $service->id, 'asset_type_id' => $type->id, 'quantity' => '1', 'unit_price' => '165.50', 'planned_mode' => 'laboratory']],
        ];
        $pdf = new \FPDF;
        $pdf->AddPage();
        $this->mock(PdfRenderer::class, fn ($mock) => $mock->shouldReceive('renderProposal')->andReturn($pdf->Output('S')));
    }

    private function issue(Proposal $proposal): ProposalRevision
    {
        return app(IssueProposalRevision::class)->execute($this->member->user, $proposal, $proposal->draftRevision->id, $proposal->fingerprint());
    }

    private function decide(Proposal $proposal, ProposalRevision $revision, string $decision): void
    {
        app(RecordProposalDecision::class)->execute($this->member->user, $proposal, $revision->id, $revision->content_hash, [
            'decision' => $decision, 'decided_at' => now($this->member->tenant->timezone)->format('Y-m-d H:i:s'),
            'method' => 'email', 'authorized_by_name' => 'Cliente fictício', 'reference' => 'Resposta registrada',
        ]);
    }

    public function test_draft_cancellation_keeps_the_document_blocks_mutations_and_allows_returns(): void
    {
        $actor = $this->member->user;
        $proposal = $this->proposalFromRequest();
        $request = $proposal->customerRequests()->sole();
        $asset = AssetFixture::existing(['customer_id' => $proposal->customer_id, 'asset_type_id' => $this->data['items'][0]['asset_type_id'], 'tag' => 'TESTE']);
        $move = fn ($type) => app(RecordAssetCustody::class)->execute($actor, $request, (string) Str::uuid(), $type, [
            'asset_ids' => [$asset->id], 'occurred_at' => '2026-01-02 15:00:00', 'condition_notes' => 'Condição registrada',
        ])->sole();
        $move(AssetCustodyEventType::Received);
        $cancel = app(CancelProposal::class);
        foreach (['   ', str_repeat('a', 2001)] as $reason) {
            try {
                $cancel->execute($actor, $proposal, $reason);
                $this->fail('Uma justificativa válida é obrigatória.');
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey('reason', $failure->errors());
            }
        }
        $draft = $proposal->draftRevision;
        $fingerprint = $proposal->fingerprint();
        $cancelled = $cancel->execute($actor, $proposal, '  Cliente desistiu  ');
        $this->assertSame('cancelled', $cancelled->displayStatus());
        $this->assertSame('Cancelada', $cancelled->statusLabel());
        $this->assertSame('Cliente desistiu', $cancelled->cancellation_reason);
        $this->assertNotNull($cancelled->cancelled_at);
        $this->assertTrue($cancelled->cancelledBy->is($this->member));
        $this->assertSame($fingerprint, $cancelled->fingerprint());
        $this->assertFalse($actor->can('receive', $request));
        $this->assertSame(AssetCustodyEventType::Returned, $move(AssetCustodyEventType::Returned)->event_type);
        $this->assertDenied(fn () => $cancel->execute($actor, $proposal, 'Outro motivo'));
        $this->assertDenied(fn () => $this->issue($proposal));
        $this->assertDenied(fn () => app(IssueProposalRevision::class)->preview($actor, $proposal, $draft->id));
        $this->assertDenied(fn () => app(SaveProposalDraft::class)->execute($actor, $this->data, $proposal, $fingerprint));
        $this->assertSame(0, $draft->items()->update(['description' => 'Alteração']));
        $this->assertSame(0, ProposalRevision::whereKey($draft->id)->update(['notes' => 'Alteração']));
        $this->assertDenied(fn () => $draft->update(['notes' => 'Alteração']));
        $audit = ActivityLog::where('tenant_id', $proposal->tenant_id)->where('subject_id', $proposal->id)->where('action', 'proposal.cancelled')->sole();
        $this->assertSame('draft', $audit->before_data['status']);
        $this->assertSame('Cliente desistiu', $audit->after_data['reason']);
    }

    public function test_cancelling_issued_proposal_revokes_links_and_pending_deliveries_without_changing_the_pdf(): void
    {
        $actor = $this->member->user;
        $proposal = $this->proposalFromRequest();
        $revision = $this->issue($proposal);
        $original = $revision->fresh()->getAttributes();
        $integration = new TenantIntegration;
        $integration->forceFill(['channel' => 'smtp', 'enabled' => true, 'last_test_at' => $time = now(), 'verified_at' => $time, 'last_test_result' => 'success',
            'configuration' => ['host' => 'smtp.example.com', 'port' => 465, 'encryption' => 'tls', 'username' => 'test', 'password' => 'FICTITIOUS', 'from_name' => 'Equipe', 'from_address' => 'test@example.com']])->save();
        $share = app(ShareProposal::class);
        $url = $share->copy($actor, $proposal->id, $revision->id);
        $send = app(SendProposal::class);
        $input = ['smtp' => true, 'smtp_to' => array_keys(ProposalRecipients::options($revision)['smtp'])];
        $preview = $send->preview($proposal->id, $revision->id, $input);
        $send->confirm($proposal->id, $revision->id, $input, (string) Str::uuid(), $preview['signature']);
        Queue::assertPushed(DeliverProposal::class, 1);
        $this->assertSame(DeliveryStatus::Pending, CommunicationDelivery::sole()->status);
        app(CancelProposal::class)->execute($actor, $proposal, 'Sem retorno');
        $this->assertSame($original, $revision->fresh()->getAttributes());
        $this->assertSame('awaiting_approval', $revision->refresh()->displayStatus());
        $this->assertNull(ProposalShareLink::sole()->token);
        $this->assertSame(DeliveryStatus::Cancelled, CommunicationDelivery::sole()->status);
        $this->assertTrue($actor->can('deliveryHistory', $proposal));
        $this->assertDenied(fn () => $share->copy($actor, $proposal->id, $revision->id));
        $this->assertDenied(fn () => $send->confirm($proposal->id, $revision->id, $input, (string) Str::uuid(), $preview['signature']));
        $this->assertDenied(fn () => $this->decide($proposal, $revision, 'approved'));
        $this->assertDenied(fn () => app(CreateProposalRevision::class)->execute($actor, $proposal, $revision->id, 'Nova versão'));
        $this->assertSame(0, WorkOrder::count());
        $this->get($url)->assertNotFound();
    }

    public function test_rejected_revision_is_preserved_while_a_new_draft_restarts_the_commercial_flow(): void
    {
        $actor = $this->member->user;
        $proposal = $this->proposalFromRequest();
        $revision = $this->issue($proposal);
        $this->decide($proposal, $revision, 'rejected');
        $this->assertSame('rejected', $proposal->refresh()->displayStatus());
        $this->assertTrue($actor->can('cancel', $proposal));
        $draft = app(CreateProposalRevision::class)->execute($actor, $proposal, $revision->id, 'Novo preço');
        $this->assertSame('draft', $proposal->refresh()->displayStatus());
        $this->assertSame('Rascunho', $proposal->fresh(['latestRevision'])->statusLabel());
        $this->assertSame('rejected', $proposal->currentRevision->status);
        $this->assertSame($draft->id, $this->issue($proposal)->id);
        $this->assertSame('awaiting_approval', $proposal->refresh()->displayStatus());
        $this->travel(31)->days();
        $this->assertSame('expired', $proposal->displayStatus());
        $result = app(CancelProposal::class)->execute($actor, $proposal, 'Prazo esgotado');
        $this->assertSame('cancelled', $result->displayStatus());
        $this->assertSame('rejected', $revision->fresh()->decision->decision);
        $this->assertSame(0, WorkOrder::count());
    }

    public function test_first_approval_prohibits_cancellation_even_if_a_later_revision_exists(): void
    {
        $actor = $this->member->user;
        $proposal = $this->proposalFromRequest();
        $revision = $this->issue($proposal);
        $this->decide($proposal, $revision, 'approved');
        $cancel = fn () => app(CancelProposal::class)->execute($actor, $proposal, 'Cliente desistiu');
        $this->assertDenied($cancel);
        app(CreateProposalRevision::class)->execute($actor, $proposal, $revision->id, 'Alteração comercial');
        $this->assertDenied($cancel);
        $this->issue($proposal->refresh());
        $this->assertDenied($cancel);
        $this->assertFalse($proposal->refresh()->isCancelled());
        $this->assertSame($revision->id, WorkOrder::sole()->source_proposal_revision_id);
    }

    public function test_owner_access_restricted_profile_and_tenant_boundaries(): void
    {
        $proposal = $this->proposalFromRequest();
        $cancel = app(CancelProposal::class);
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::ProposalsManage);
        $this->assertDenied(fn () => $cancel->execute($foreign->user, $proposal, 'Outro cliente'));
        $member = $this->member;
        $context = app(TenantContext::class);
        $context->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(),
            $member->tenant, $member->id, 'Teste de cancelamento', 'password');
        $this->activate($member);
        $role = $this->roleWith([PermissionKey::ProposalsRecordDecision]);
        $switch = app(SwitchActingMode::class);
        $switch->execute($member->user, $role->id, $context->modeStamp());
        $this->assertTrue($member->user->can('view', $proposal));
        $this->assertFalse($member->user->can('cancel', $proposal));
        $this->assertDenied(fn () => $cancel->execute($member->user, $proposal, 'Sem permissão'));
        $switch->execute($member->user, null, $context->modeStamp());
        $this->assertTrue($cancel->execute($member->user, $proposal, 'Desistência')->isCancelled());
    }
}
