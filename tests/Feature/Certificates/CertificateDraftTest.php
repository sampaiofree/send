<?php

namespace Tests\Feature\Certificates;

use App\Actions\Assets\SaveAsset;
use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Authorization\ManageTechnicalAuthorization;
use App\Actions\Certificates\PrepareCertificateIdentification;
use App\Actions\Certificates\PublishCertificateRevision;
use App\Actions\Certificates\ReviewCertificate;
use App\Actions\Certificates\SaveCertificateDraft;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Executions\RecordExecutionItem;
use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Actions\Portal\ManageCustomerPortal;
use App\Actions\Services\SaveService;
use App\Actions\Services\SaveServiceCategory;
use App\Actions\WorkOrders\ReleaseWorkOrder;
use App\Actions\WorkOrders\SaveDirectWorkOrder;
use App\Enums\DocumentType;
use App\Enums\FilePurpose;
use App\Enums\PermissionKey;
use App\Enums\TechnicalClassification;
use App\Filament\Resources\CertificateResource\Pages\EditCertificateDraft;
use App\Filament\Resources\CertificateResource\Pages\ListCertificates;
use App\Filament\Resources\WorkOrderResource\Pages\ServiceExecutionItemPage;
use App\Filament\Resources\WorkOrderResource\Pages\ViewWorkOrder;
use App\Jobs\PublishCertificate;
use App\Models\Asset;
use App\Models\Certificate;
use App\Models\CertificatePublicationRequest;
use App\Models\CertificateRevision;
use App\Models\CertificateTemplateVersion;
use App\Models\Customer;
use App\Models\DocumentNumber;
use App\Models\ServiceDueRecord;
use App\Models\ServiceExecutionItem;
use App\Models\TechnicalAuthorization;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Certificates\CertificateContent;
use App\Services\Certificates\CertificateReviewReadiness;
use App\Services\Certificates\PressureGaugeTemplate;
use App\Services\Documents\PdfRenderer;
use App\Services\Documents\PdfValidator;
use App\Services\Interventions\CurrentDueDateQuery;
use App\Services\Numbering\NumberingDefaults;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Authorization\AuthorizationTestCase;

class CertificateDraftTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private ServiceExecutionItem $item;

    private Asset $asset;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomersManage, PermissionKey::AssetsManage, PermissionKey::AssetTypesManage, PermissionKey::ServicesManage, PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease, PermissionKey::ExecutionsRecord, PermissionKey::CertificatesDraft, PermissionKey::TechnicalAuthorizationsManage);
        $numbering = TenantMembership::factory()->for($member->tenant)->create();
        $this->roleFor($numbering, PermissionKey::NumberingManage);
        $this->activate($numbering);
        app(ConfigureDocumentNumbering::class)->execute($numbering->user, DocumentType::Certificate, ['default' => array_replace(NumberingDefaults::format(DocumentType::Certificate), ['prefix' => 'DEMO-CERT-'])]);
        $this->activate($member);
        $actor = $member->user;
        $customer = app(ManageCustomers::class)->save($actor, null, ['person_type' => 'company', 'legal_name' => 'Laboratório cliente fictício', 'new_locations' => [['name' => 'Unidade demo', 'type' => 'site']]]);
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Manômetro fictício', 'active' => true, 'fields' => [['label' => 'Faixa de medição', 'type' => 'decimal', 'required' => true]]]);
        $this->asset = $asset = app(SaveAsset::class)->execute($actor, null, ['customer_id' => $customer->id, 'asset_type_id' => $type->id, 'status' => 'active', 'tag' => 'MAN-DOC', 'serial_number' => 'SERIE-DEMO']);
        $category = app(SaveServiceCategory::class)->execute($actor, null, ['name' => 'Calibração demo', 'active' => true]);
        $service = app(SaveService::class)->execute($actor, null, [
            'name' => 'Calibração fictícia', 'service_category_id' => $category->id, 'execution_modes' => 'laboratory',
            'compatibility_mode' => 'specific', 'asset_type_ids' => [$type->id], 'billing_unit' => 'unidade',
            'requires_asset' => true, 'requires_document' => true, 'requires_technical_approval' => true, 'active' => true,
            'document_kinds' => array_fill_keys(['accredited', 'non_accredited', 'not_applicable'], 'certificate'),
            'native_template' => PressureGaugeTemplate::KEY,
        ]);
        $order = app(SaveDirectWorkOrder::class)->execute($actor, [
            'customer_id' => $customer->id, 'direct_reason' => 'Homologação fictícia', 'scope' => 'Calibração de manômetro', 'coordinator_membership_id' => $member->id,
            'items' => [['service_id' => $service->id, 'asset_id' => $asset->id, 'quantity' => '1', 'planned_mode' => 'laboratory']],
        ]);
        $order = app(ReleaseWorkOrder::class)->execute($actor, $order, $order->fingerprint(), ['authorized_by_name' => 'Responsável fictício', 'method' => 'email', 'reference' => 'DEMO', 'occurred_at' => '2025-01-01 09:00:00']);
        $this->item = app(RecordExecutionItem::class)->create($actor, $order, (string) Str::uuid(), [
            'planned_item_id' => $order->releasedRevision->items()->sole()->id,
            'service_id' => $service->id, 'asset_id' => $asset->id, 'quantity' => '1', 'mode' => 'laboratory',
            'status' => 'performed', 'classification' => 'non_accredited', 'performed_on' => '2025-01-03',
            'technical' => ['procedure' => 'Procedimento de demonstração', 'results' => 'Valores manuais registrados'],
            'next_intervention' => ['next_due_date' => '2027-02-03', 'source' => 'customer'],
        ]);
    }

    public function test_draft_identity_snapshots_manual_data_and_idempotency(): void
    {
        $actor = $this->member->user;
        $action = app(SaveCertificateDraft::class);
        $before = DocumentNumber::query()->count();
        $certificate = $action->create($actor, $this->item->id);
        $this->assertSame($certificate->id, $action->create($actor, $this->item->id)->id);
        $revision = $certificate->draft()->sole();
        $this->assertSame('draft', $revision->status);
        $this->assertSame('non_accredited', $revision->classification);
        $this->assertSame(0, $revision->revision_no);
        $this->assertSame(PressureGaugeTemplate::KEY, $revision->template->template_key);
        $this->assertSame('MAN-DOC', $revision->asset_snapshot['tag']);
        $this->assertSame('Valores manuais registrados', $revision->technical_snapshot['results_notes']);
        $this->assertSame('2027-02-03', $revision->next_due_date->toDateString());
        $this->assertNull($certificate->document_number_id);
        $this->assertSame($before, DocumentNumber::query()->count());

        app(SaveAsset::class)->execute($actor, $this->asset, ['customer_id' => $this->asset->customer_id, 'asset_type_id' => $this->asset->asset_type_id, 'tag' => 'MAN-ATUALIZADO']);
        $input = ['issue_date' => '2025-01-04', 'technical' => [
            'results_notes' => 'Valores manuais registrados',
            'indicated_unit' => 'bar',
            'standards' => [['identifier' => 'PAD-FICTÍCIO', 'certificate_number' => 'REF-001']],
            'rows' => [['indicated' => '5,000', 'cycle_1_up' => '5.001'], ['indicated' => '10,000', 'cycle_1_up' => '10.002']],
        ], 'next_intervention' => ['next_due_date' => '2027-02-03', 'source' => 'customer']];
        $initialHash = $revision->content_hash;
        $saved = $action->save($actor, $certificate, $initialHash, $input);
        $this->assertSame('MAN-DOC', $saved->asset_snapshot['tag']);
        $this->assertSame('5,000', $saved->technical_snapshot['rows'][0]['indicated']);
        $this->assertSame('5.001', $saved->technical_snapshot['rows'][0]['cycle_1_up']);
        $this->assertNotSame($initialHash, $saved->content_hash);
        $this->assertSame($saved->content_hash, $action->save($actor, $certificate, $saved->content_hash, $input)->content_hash);
        $input['technical']['rows'] = array_reverse($input['technical']['rows']);
        $reordered = $action->save($actor, $certificate, $saved->content_hash, $input);
        $this->assertNotSame($saved->content_hash, $reordered->content_hash);
        $this->assertSame('Valores manuais registrados', $this->item->currentTechnicalRecord->data['results']);
        $this->assertCount(1, $certificate->revisions);
        $this->assertDenied(fn () => $reordered->update(['status' => 'published']));
        $this->assertDenied(fn () => $certificate->delete());
        $this->assertDenied(fn () => CertificateTemplateVersion::query()->whereKey($saved->template_version_id)->update(['renderer_key' => 'pdf.demo-v1']));
        $this->expectException(ValidationException::class);
        $action->save($actor, $certificate, $initialHash, $input);
    }

    public function test_ineligible_and_cross_tenant_access_is_denied(): void
    {
        $actor = $this->member->user;
        $action = app(SaveCertificateDraft::class);
        $certificate = $action->create($actor, $this->item->id);
        $hash = $certificate->draft->content_hash;
        try {
            $action->save($actor, $certificate, $hash, ['technical' => ['rows' => [['indicated' => 'inválido']]]]);
            $this->fail('Invalid measurement accepted');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('technical.rows.0.indicated', $failure->errors());
        }
        $this->assertSame($hash, $certificate->draft()->sole()->content_hash);
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::CertificatesDraft);
        $this->assertDenied(fn () => $action->create($other->user, $this->item->id));
        $this->assertDenied(fn () => $action->save($other->user, $certificate, $hash, ['technical' => []]));
        $this->assertSame(0, Certificate::query()->count());
        $this->actingAs($other->user);
        $this->get(route('certificates.draft-preview', ['tenant' => $other->tenant->slug, 'certificate' => $certificate->id]))->assertNotFound();
    }

    public function test_draft_editor_and_private_pdf_preview(): void
    {
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $this->item->work_order_id, 'item' => $this->item->id])->assertSee('Elaborar certificado');
        Livewire::test(ListCertificates::class)->callAction('createDraft', ['execution_item_id' => $this->item->id])->assertHasNoActionErrors()->assertRedirect();
        $certificate = Certificate::sole();
        $this->assertSame(0, $certificate->draft->revision_no);
        Livewire::test(EditCertificateDraft::class, ['record' => $certificate->id])
            ->assertSee('MAN-DOC')->assertSee('Padrões e rastreabilidade')
            ->fillForm(['technical' => ['procedure_description' => 'Procedimento fictício', 'rows' => [['indicated' => '1.000', 'cycle_1_up' => '1.002']]], 'next_intervention' => ['next_due_date' => null, 'source' => null]])
            ->call('save')->assertHasNoFormErrors();
        $revision = CertificateRevision::sole();
        $this->assertSame('1.000', $revision->technical_snapshot['rows'][0]['indicated']);
        $this->assertNull($revision->next_due_date);
        $response = $this->get(route('certificates.draft-preview', ['tenant' => $this->member->tenant->slug, 'certificate' => $certificate->id]));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertGreaterThan(0, app(PdfValidator::class)->inspect($response->getContent())->getPageCount());
        $this->activate($this->member);
        $this->assertSame('draft', $revision->refresh()->status);
    }

    public function test_classification_and_permissions_are_independent_from_execution(): void
    {
        $actor = $this->member->user;
        app(RecordExecutionItem::class)->update($actor, $this->item, app(RecordExecutionItem::class)->fingerprint($this->item), ['status' => 'performed', 'performed_on' => '2025-01-03', 'classification' => 'accredited']);
        try {
            app(SaveCertificateDraft::class)->create($actor, $this->item->id);
            $this->fail('Accredited item accepted on non-accredited template');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('execution_item_id', $failure->errors());
        }
        $this->assertSame(0, Certificate::query()->count());
        $member = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::ExecutionsRecord);
        $this->assertDenied(fn () => app(SaveCertificateDraft::class)->create($member->user, $this->item->id));
    }

    private function completeDraft(bool $completeSpecifications = true): Certificate
    {
        $drafts = app(SaveCertificateDraft::class);
        $certificate = $drafts->create($this->member->user, $this->item->id);
        $revision = $drafts->save($this->member->user, $certificate, $certificate->draft->content_hash, [
            'issue_date' => '2025-01-04',
            'next_intervention' => ['next_due_date' => '2027-02-03', 'source' => 'customer'],
            'technical' => [
                'procedure_description' => 'Procedimento fictício', 'temperature' => '22,50', 'humidity' => '55,00',
                'indicated_unit' => 'bar', 'reference_unit' => 'bar',
                'standards' => [['identifier' => 'PAD-DEMO', 'certificate_number' => 'REF-DEMO', 'laboratory' => 'Laboratório fictício']],
                'rows' => [['indicated' => '1,000', 'cycle_1_up' => '1,002']],
            ],
        ]);
        if ($completeSpecifications) {
            $this->completeSpecifications($certificate, $revision);
        }

        return $certificate->refresh();
    }

    private function completeSpecifications(Certificate $certificate, CertificateRevision $revision): CertificateRevision
    {
        $asset = $this->asset->fresh();
        $key = $asset->schemaVersion->schema['fields'][0]['key'];
        app(SaveAsset::class)->saveSpecifications($this->member->user, $asset, $asset->asset_type_version_id, $asset->specifications, [$key => '10.000']);

        return app(SaveCertificateDraft::class)->refreshSpecifications($this->member->user, $certificate, $revision->content_hash);
    }

    private function reviewer(PermissionKey ...$keys): TenantMembership
    {
        $member = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($member, ...$keys);

        return $member;
    }

    public function test_review_requires_complete_specifications_and_vigente_authorization_and_preserves_the_candidate(): void
    {
        Storage::fake('private');
        $certificate = $this->completeDraft(false);
        $review = app(ReviewCertificate::class);
        $revision = $certificate->workingRevision()->sole();
        $this->assertStringContainsString('Faixa de medição', implode(' ', app(CertificateReviewReadiness::class)->issues($revision)));
        try {
            $review->submit($this->member->user, $certificate, $revision->workflowFingerprint());
            $this->fail('Incomplete specifications accepted');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('review', $failure->errors());
        }
        $this->assertSame('draft', $revision->refresh()->status);
        $this->assertSame(0, $revision->files()->count());

        $revision = $this->completeSpecifications($certificate, $revision);
        $stale = $revision->workflowFingerprint();
        $revision = $review->submit($this->member->user, $certificate, $stale);
        $this->assertSame('awaiting_approval', $revision->status);
        $candidate = $revision->candidate;
        $this->assertSame(FilePurpose::CertificateCandidate, $candidate->purpose);
        Storage::disk('private')->assertExists($candidate->storage_key);
        $this->assertSame($candidate->sha256, hash('sha256', Storage::disk('private')->get($candidate->storage_key)));
        $submitted = $revision->reviewEvents()->sole();
        $this->assertSame('submitted', $submitted->event_type);
        $this->assertEquals(CertificateContent::snapshot($revision), $submitted->content_snapshot);
        try {
            $review->submit($this->member->user, $certificate, $stale);
            $this->fail('A repeated request changed the submitted revision');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('review', $failure->errors());
        }
        $this->assertSame(1, $revision->files()->count());
        $this->assertDenied(fn () => app(SaveCertificateDraft::class)->save($this->member->user, $certificate, $revision->content_hash, ['technical' => []]));

        $reviewer = $this->reviewer(PermissionKey::CertificatesReview);
        $signer = $this->reviewer(PermissionKey::CertificatesApprove);
        $authorizationAction = app(ManageTechnicalAuthorization::class);
        $wrongScope = $authorizationAction->grant($this->member->user, $signer, $this->item->service, TechnicalClassification::Accredited, '2025-01-01');
        $this->activate($reviewer);
        $revision = $review->check($reviewer->user, $certificate, $revision->workflowFingerprint());
        $this->assertNotNull($revision->checked_event_id);
        $this->assertSame('checked', $revision->checkedEvent->event_type);

        $this->activate($signer);
        $this->assertDenied(fn () => $review->approve($signer->user, $certificate, $revision->workflowFingerprint()));
        $this->activate($this->member);
        $expired = $authorizationAction->grant($this->member->user, $signer, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01', '2025-01-31');
        $this->activate($signer);
        $this->assertDenied(fn () => $review->approve($signer->user, $certificate, $revision->workflowFingerprint()));
        $this->activate($this->member);
        $approval = $authorizationAction->grant($this->member->user, $signer, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01');
        $authorizationAction->revoke($this->member->user, $approval);
        $this->activate($signer);
        $this->assertDenied(fn () => $review->approve($signer->user, $certificate, $revision->workflowFingerprint()));
        $this->activate($this->member);
        $approval = $authorizationAction->grant($this->member->user, $signer, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01');
        $this->activate($signer);
        $revision = $review->approve($signer->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame('approved', $revision->status);
        $this->assertSame($approval->id, $revision->approvedEvent->technical_authorization_id);
        $this->assertSame($signer->id, $revision->approvedEvent->actor_membership_id);
        $this->assertSame($revision->content_hash, $revision->approvedEvent->content_hash);
        $this->assertSame($candidate->sha256, $revision->approvedEvent->pdf_sha256);
        $this->assertNotNull($certificate->refresh()->document_number_id);
        $this->assertNotNull($revision->public_token);
        $this->assertSame(['submitted', 'checked', 'approved'], $revision->reviewEvents()->orderBy('id')->pluck('event_type')->all());

        $this->actingAs($signer->user);
        $response = $this->get(route('certificates.draft-preview', ['tenant' => $signer->tenant->slug, 'certificate' => $certificate->id]));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame($candidate->sha256, hash('sha256', $response->getContent()));
        $this->activate($signer);
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::CertificatesReview);
        $this->assertDenied(fn () => $review->check($other->user, $certificate, $revision->workflowFingerprint()));
        $this->actingAs($other->user);
        $this->get(route('private-files.download', ['tenant' => $other->tenant->slug, 'identifier' => $candidate->identifier]))->assertNotFound();
    }

    public function test_return_and_reopen_invalidate_prior_approval_without_losing_files(): void
    {
        Storage::fake('private');
        $certificate = $this->completeDraft();
        $review = app(ReviewCertificate::class);
        $reviewer = $this->reviewer(PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove);
        app(ManageTechnicalAuthorization::class)->grant($this->member->user, $reviewer, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01');
        $revision = $review->submit($this->member->user, $certificate, $certificate->workingRevision()->sole()->workflowFingerprint());
        $firstFile = $revision->candidate;
        $this->activate($reviewer);
        $revision = $review->returnForCorrection($reviewer->user, $certificate, $revision->workflowFingerprint(), 'Revise os resultados registrados.');
        $this->assertSame('returned', $revision->status);
        $this->assertSame('Revise os resultados registrados.', $revision->reviewEvents()->latest('id')->first()->reason);

        $this->activate($this->member);
        $revision = $review->reopen($this->member->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame('draft', $revision->status);
        $this->assertNull($revision->candidate_file_id);
        $this->assertSame(1, $revision->files()->count());

        $revision = $review->submit($this->member->user, $certificate, $revision->workflowFingerprint());
        $secondFile = $revision->candidate;
        $this->assertNotSame($firstFile->id, $secondFile->id);
        $this->activate($reviewer);
        try {
            $review->approve($reviewer->user, $certificate, $revision->workflowFingerprint());
            $this->fail('Approval without conference was accepted');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('review', $failure->errors());
        }
        $revision = $review->check($reviewer->user, $certificate, $revision->workflowFingerprint());
        $revision = $review->approve($reviewer->user, $certificate, $revision->workflowFingerprint());
        $approved = $revision->approvedEvent;
        $this->activate($this->member);
        $revision = $review->reopen($this->member->user, $certificate, $revision->workflowFingerprint(), 'Corrigir a observação técnica.');
        $this->assertSame('draft', $revision->status);
        $this->assertNull($revision->approved_event_id);
        $this->assertNull($revision->checked_event_id);
        $this->assertNull($revision->candidate_file_id);
        $this->assertSame('approval_invalidated', $revision->reviewEvents()->latest('id')->first()->event_type);
        $input = ['technical' => $revision->technical_snapshot + ['observations' => 'Conteúdo alterado']];
        $changed = app(SaveCertificateDraft::class)->save($this->member->user, $certificate, $revision->content_hash, $input);
        $this->assertNotSame($approved->content_hash, $changed->content_hash);
        $this->assertSame(2, $revision->files()->count());
        $this->assertSame($approved->pdf_sha256, $secondFile->sha256);
        $this->assertSame('approved', $approved->refresh()->event_type);
        Storage::disk('private')->assertExists($firstFile->storage_key);
        Storage::disk('private')->assertExists($secondFile->storage_key);
        $this->assertDenied(fn () => $approved->update(['reason' => 'Alteração indevida']));
    }

    public function test_corrupt_candidate_blocks_conference_and_return_allows_new_draft(): void
    {
        Storage::fake('private');
        $certificate = $this->completeDraft();
        $review = app(ReviewCertificate::class);
        $revision = $review->submit($this->member->user, $certificate, $certificate->workingRevision()->sole()->workflowFingerprint());
        $candidate = $revision->candidate;
        Storage::disk('private')->put($candidate->storage_key, 'arquivo corrompido');
        $reviewer = $this->reviewer(PermissionKey::CertificatesReview);
        $this->activate($reviewer);
        try {
            $review->check($reviewer->user, $certificate, $revision->workflowFingerprint());
            $this->fail('Invalid PDF accepted');
        } catch (HttpException $failure) {
            $this->assertSame(409, $failure->getStatusCode());
        }
        $this->assertNull($revision->refresh()->checked_event_id);
        $this->assertSame(1, $revision->reviewEvents()->count());
        $revision = $review->returnForCorrection($reviewer->user, $certificate, $revision->workflowFingerprint(), 'PDF indisponível');
        $this->activate($this->member);
        $revision = $review->reopen($this->member->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame('draft', $revision->status);
        $this->assertSame(1, $revision->files()->count());
    }

    public function test_review_interface_submits_and_applies_read_only_state(): void
    {
        Storage::fake('private');
        $certificate = $this->completeDraft();
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        Livewire::test(EditCertificateDraft::class, ['record' => $certificate->id])
            ->assertActionVisible('submit')->callAction('submit')->assertHasNoActionErrors()->assertSee('Para conferir');
        $this->assertSame('awaiting_approval', $certificate->workingRevision()->sole()->status);
        $reviewer = $this->reviewer(PermissionKey::CertificatesReview);
        $this->activate($reviewer);
        $this->actingAs($reviewer->user);
        Livewire::test(EditCertificateDraft::class, ['record' => $certificate->id])
            ->assertActionVisible('check')->assertActionHidden('approve')->callAction('check')->assertHasNoActionErrors()->assertSee('Para aprovar');
        $this->assertNotNull($certificate->workingRevision()->sole()->checked_event_id);
    }

    private function approveNumberedCertificate(): Certificate
    {
        $certificate = $this->completeDraft();
        $draft = $certificate->workingRevision()->sole();
        $review = app(ReviewCertificate::class);
        $revision = $review->submit($this->member->user, $certificate, $draft->workflowFingerprint());
        $signer = $this->reviewer(PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove);
        app(ManageTechnicalAuthorization::class)->grant($this->member->user, $signer, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01');
        $this->activate($signer);
        $revision = $review->check($signer->user, $certificate, $revision->workflowFingerprint());
        $review->approve($signer->user, $certificate, $revision->workflowFingerprint());
        $this->activate($this->member);

        return $certificate->refresh();
    }

    public function test_publication_preserves_exact_approved_bytes_number_and_due_record(): void
    {
        Storage::fake('private');
        Queue::fake();
        $certificate = $this->approveNumberedCertificate();
        $otherAsset = app(SaveAsset::class)->execute($this->member->user, null, [
            'customer_id' => $this->asset->customer_id, 'asset_type_id' => $this->asset->asset_type_id, 'status' => 'active', 'tag' => 'OUTRO-ITEM',
        ]);
        $otherItem = app(RecordExecutionItem::class)->create($this->member->user, $this->item->execution->workOrder, (string) Str::uuid(), [
            'service_id' => $this->item->service_id, 'asset_id' => $otherAsset->id, 'quantity' => '1', 'mode' => 'laboratory',
            'status' => 'performed', 'classification' => 'non_accredited', 'performed_on' => '2025-01-03',
            'difference_reason' => 'Equipamento adicional fictício',
        ]);
        $this->assertNotEmpty($otherItem->discrepancies);
        $revision = $certificate->workingRevision()->sole();
        $number = $certificate->number->display_number;
        $token = $revision->public_token;
        $this->assertStringStartsWith('DEMO-CERT-', $number);
        $this->assertTrue(Str::isUuid($token));
        $this->assertStringContainsString($token, $revision->verification_url);
        $this->assertSame(2, $revision->template->version_no);
        $candidate = $revision->candidate;
        $approvedHash = $revision->approvedEvent->pdf_sha256;
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $this->activate($publisher);
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame('queued', $request->status);
        $duplicate = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame($request->request_key, $duplicate->request_key);
        Queue::assertPushed(PublishCertificate::class, 1);
        $this->assertSame('approved', $revision->refresh()->status);
        $publish->process($publisher->user, $request->id, $request->request_key);
        $revision->refresh();
        $this->assertSame('published', $revision->status);
        $this->assertSame($revision->id, $certificate->refresh()->current_published_revision_id);
        $this->assertSame($approvedHash, $revision->pdf_sha256);
        $this->assertSame($approvedHash, $revision->finalPdf->sha256);
        $this->assertSame(Storage::disk('private')->get($candidate->storage_key), Storage::disk('private')->get($revision->finalPdf->storage_key));
        $this->assertNotSame($candidate->id, $revision->final_pdf_file_id);
        $this->assertSame('completed', $request->refresh()->status);
        $due = ServiceDueRecord::query()->sole();
        $this->assertSame($revision->id, $due->certificate_revision_id);
        $this->assertSame($revision->approvedEvent->actor_membership_id, $due->confirmed_by_membership_id);
        $this->assertSame('2027-02-03', $due->next_due_date?->toDateString());
        $this->assertSame($token, $revision->public_token);
        $this->assertSame($number, $certificate->number->display_number);
        $publish->process($publisher->user, $request->id, $request->request_key);
        $this->assertSame($request->id, $publish->request($publisher->user, $certificate, $revision->workflowFingerprint())->id);
        $this->assertSame(1, ServiceDueRecord::query()->count());
        $this->assertSame(1, $revision->reviewEvents()->where('event_type', 'published')->count());
        $this->assertSame(2, $revision->files()->count());
        $this->assertDenied(fn () => app(ReviewCertificate::class)->reopen($publisher->user, $certificate, $revision->workflowFingerprint(), 'Correção'));

        $this->activate($this->member);
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        Livewire::test(ViewWorkOrder::class, ['record' => $this->item->work_order_id])
            ->assertActionVisible('registerExecution')->set('tab', 'executions')->assertActionHidden('registerExecution')
            ->assertSee($number)->assertSee('Publicado');
        $operationalViewer = $this->reviewer(PermissionKey::WorkOrdersManage);
        $this->activate($operationalViewer);
        $this->actingAs($operationalViewer->user);
        Livewire::test(ViewWorkOrder::class, ['record' => $this->item->work_order_id])
            ->set('tab', 'executions')->assertDontSee($number)->assertDontSee('Publicado');
        $this->activate($this->member);
        $confirmed = app(CurrentDueDateQuery::class)->forAsset($this->member->user, $this->asset)->sole();
        $this->assertTrue($confirmed['confirmed']);
        $this->assertSame('2027-02-03', $confirmed['definition']['next_due_date']);
        app(SaveAsset::class)->execute($this->member->user, $this->asset, ['customer_id' => $this->asset->customer_id, 'asset_type_id' => $this->asset->asset_type_id, 'tag' => 'TAG-ALTERADO']);
        $this->actingAs($publisher->user);
        $this->activate($publisher);
        $response = $this->get(route('certificates.draft-preview', ['tenant' => $publisher->tenant->slug, 'certificate' => $certificate->id]));
        $response->assertOk();
        $this->assertSame($approvedHash, hash('sha256', $response->getContent()));
        $this->get($revision->verification_url)->assertNotFound();
    }

    public function test_failed_publication_can_retry_and_does_not_duplicate_identity(): void
    {
        Storage::fake('private');
        Queue::fake();
        $certificate = $this->approveNumberedCertificate();
        $revision = $certificate->workingRevision()->sole();
        $candidate = $revision->candidate;
        $originalBytes = Storage::disk('private')->get($candidate->storage_key);
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $this->activate($publisher);
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
        $this->assertTrue($request->isProcessing());
        // Recover a request when its worker was interrupted before processing it.
        $this->travel((int) config('queue.connections.redis.retry_after') + 1)->seconds();
        $this->assertFalse($request->isProcessing());
        $interruptedKey = $request->request_key;
        $request = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
        $this->assertNotSame($interruptedKey, $request->request_key);
        $publish->process($publisher->user, $request->id, $interruptedKey);
        $this->assertSame('approved', $revision->refresh()->status);
        Storage::disk('private')->put($candidate->storage_key, 'corrompido');
        $publish->process($publisher->user, $request->id, $request->request_key);
        $this->assertSame('failed', $request->refresh()->status);
        $this->assertSame('approved', $revision->refresh()->status);
        $this->assertNull($revision->final_pdf_file_id);
        $this->assertSame(0, ServiceDueRecord::query()->count());
        $oldKey = $request->request_key;
        Storage::disk('private')->put($candidate->storage_key, $originalBytes);
        $retry = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame($request->id, $retry->id);
        $this->assertNotSame($oldKey, $retry->request_key);
        $publish->process($publisher->user, $request->id, $oldKey);
        $this->assertSame('approved', $revision->refresh()->status);
        $publish->process($publisher->user, $retry->id, $retry->request_key);
        $this->assertSame('published', $revision->refresh()->status);
    }

    public function test_public_verification_exposes_only_the_published_demo_revision(): void
    {
        Storage::fake('private');
        Queue::fake();
        $tenant = $this->member->tenant;
        $tenant->update(['slug' => 'ui-preview-'.Str::lower(Str::random(12)), 'legal_name' => 'Emissora fictícia de demonstração']);
        $this->activate($this->member);
        $certificate = $this->completeDraft();
        $draft = $certificate->workingRevision()->sole();
        $revision = app(PrepareCertificateIdentification::class)->execute($this->member->user, $certificate, $draft->workflowFingerprint());
        $url = $revision->verification_url;
        $unknown = $this->get(route('certificates.public-verification', ['token' => (string) Str::uuid()]))
            ->assertNotFound()->assertSee('Certificado não localizado')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->assertStringContainsString('no-store', $unknown->headers->get('Cache-Control'));
        $this->assertSame($unknown->getContent(), $this->get($url)->assertNotFound()->getContent());
        $this->assertSame($unknown->getContent(), $this->get(route('certificates.public-verification', ['token' => 'identificador-invalido']))->assertNotFound()->getContent());

        $this->activate($this->member);
        $review = app(ReviewCertificate::class);
        $revision = $review->submit($this->member->user, $certificate, $revision->workflowFingerprint());
        $signer = $this->reviewer(PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove);
        app(ManageTechnicalAuthorization::class)->grant($this->member->user, $signer, $this->item->service, TechnicalClassification::NonAccredited, '2025-01-01');
        $this->activate($signer);
        $revision = $review->check($signer->user, $certificate, $revision->workflowFingerprint());
        $revision = $review->approve($signer->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame($unknown->getContent(), $this->get($url)->assertNotFound()->getContent());

        $this->activate($this->member);
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $this->activate($publisher);
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame($unknown->getContent(), $this->get($url)->assertNotFound()->getContent());
        $this->activate($publisher);
        $publish->process($publisher->user, $request->id, $request->request_key);
        $revision->refresh();
        $this->assertSame('published', $revision->status);
        $number = $certificate->refresh()->number->display_number;
        $privateUrl = route('private-files.download', ['tenant' => $tenant->slug, 'identifier' => $revision->finalPdf->identifier]);
        $privateHash = $revision->pdf_sha256;
        $tenant->update(['legal_name' => 'Nome alterado após publicação']);

        // A later date does not change the registered state of the revision.
        $this->travelTo($revision->next_due_date->addDay());
        $response = $this->get($url)->assertOk()->assertSee('Certificado vigente')->assertSee($number)
            ->assertSee('Emissora fictícia de demonstração')->assertSee('04/01/2025')
            ->assertSee('Documento de demonstração sem validade técnica.')
            ->assertDontSee('Nome alterado após publicação')->assertDontSee('Laboratório cliente fictício')
            ->assertDontSee('MAN-DOC')->assertDontSee('SERIE-DEMO')->assertDontSee('Procedimento fictício')
            ->assertDontSee('PAD-DEMO')->assertDontSee('03/02/2027')->assertDontSee($privateHash)
            ->assertDontSee($privateUrl)->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')->assertHeaderMissing('Set-Cookie');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->get($privateUrl)->assertRedirect(route('filament.app.auth.login'));

        config(['ui.preview_enabled' => false]);
        $this->assertSame($unknown->getContent(), $this->get($url)->assertNotFound()->getContent());
        config(['ui.preview_enabled' => true]);
        $tenant->update(['status' => 'inactive']);
        $this->assertSame($unknown->getContent(), $this->get($url)->assertNotFound()->getContent());
    }

    public function test_public_verification_limits_requests_across_tokens(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->get(route('certificates.public-verification', ['token' => (string) Str::uuid()]))->assertNotFound();
        }
        $response = $this->get(route('certificates.public-verification', ['token' => (string) Str::uuid()]))
            ->assertStatus(429)->assertSee('Limite de consultas atingido')->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertGreaterThan(0, (int) $response->headers->get('Retry-After'));
    }

    public function test_portal_invitation_login_and_download_are_bound_to_the_selected_customer(): void
    {
        Storage::fake('private');
        Queue::fake();
        $tenant = $this->member->tenant;
        $tenant->update(['slug' => 'ui-preview-'.Str::lower(Str::random(12))]);
        $this->activate($this->member);
        $certificate = $this->approveNumberedCertificate();
        $revision = $certificate->workingRevision()->sole();
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $this->activate($publisher);
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
        $publish->process($publisher->user, $request->id, $request->request_key);
        $revision->refresh();
        $this->assertSame('published', $revision->status);
        $approvedHash = $revision->pdf_sha256;
        $number = $certificate->refresh()->number->display_number;
        $internalFile = route('private-files.download', ['tenant' => $tenant->slug, 'identifier' => $revision->finalPdf->identifier]);
        $portalUrl = route('portal.certificates', ['tenant' => $tenant->slug]);
        $download = route('portal.download', ['tenant' => $tenant->slug, 'revision' => $revision->id]);
        $login = route('portal.authenticate', ['tenant' => $tenant->slug]);
        $claim = route('portal.claim', ['tenant' => $tenant->slug]);
        $this->get($download)->assertRedirect(route('portal.login', ['tenant' => $tenant->slug]));

        $this->activate($this->member);
        $customer = Customer::query()->findOrFail($certificate->customer_id);
        $manager = app(ManageCustomerPortal::class);
        $email = 'cliente-'.Str::random(12).'@example.test';
        $password = 'SenhaFicticia#2026';
        $token = parse_url($manager->issue($this->member->user, $customer, 'Cliente fictício', $email), PHP_URL_FRAGMENT);
        $this->assertSame(hash('sha256', $token), $customer->portalInvites()->sole()->token_hash);
        $this->assertFalse(User::query()->where('email', $email)->exists());
        $this->post($claim, ['token' => $token, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])
            ->assertOk()->assertSee('Seu acesso está ativo');
        $this->post($claim, ['token' => $token, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertStatus(422);
        $portalUser = User::where('email', $email)->sole();
        $this->assertFalse($portalUser->memberships()->exists());
        $this->assertTrue(Hash::check($password, $portalUser->password));

        $this->activate($this->member);
        $linkA = $customer->portalUsers()->sole();
        try {
            $manager->issue($this->member->user, $customer, 'Outro usuário fictício', 'outro@example.test');
            $this->fail('A second portal account was invited while an active account exists');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey('recipient_email', $failure->errors());
        }
        $this->post($login, ['email' => $email, 'password' => 'senha incorreta'])->assertStatus(422);
        $this->post($login, ['email' => $email, 'password' => $password])->assertRedirect($portalUrl);
        $this->get($portalUrl)->assertOk()->assertSee($number)->assertSee('MAN-DOC')->assertDontSee('Procedimento fictício');
        $response = $this->get($download)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame($approvedHash, hash('sha256', $response->getContent()));
        $this->get($internalFile)->assertRedirect(route('filament.app.auth.login'));
        $this->assertSame($linkA->id, DB::table('activity_logs')->where('action', 'portal.certificate_downloaded')->where('subject_id', $revision->id)->sole()->actor_portal_link_id);

        // A second client in the same tenant can use the same global identity,
        // but selecting that link grants access only to that client's documents.
        $this->activate($this->member);
        $other = app(ManageCustomers::class)->save($this->member->user, null, ['person_type' => 'company', 'legal_name' => 'Outro cliente fictício']);
        $otherToken = parse_url($manager->issue($this->member->user, $other, 'Cliente fictício', $email), PHP_URL_FRAGMENT);
        $this->post($claim, ['token' => $otherToken, 'email' => $email, 'password' => 'nova senha indevida', 'password_confirmation' => 'nova senha indevida'])->assertStatus(422);
        $this->post($claim, ['token' => $otherToken, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertOk();
        $this->activate($this->member);
        $linkB = $other->portalUsers()->sole();
        $this->post(route('portal.select-customer', ['tenant' => $tenant->slug]), ['link' => $linkB->id])->assertRedirect($portalUrl);
        $this->get($portalUrl)->assertOk()->assertSee('Outro cliente fictício')->assertDontSee($number);
        $this->get($download.'?customer_id='.$customer->id)->assertNotFound();
        $this->post(route('portal.select-customer', ['tenant' => $tenant->slug]), ['link' => $linkA->id])->assertRedirect($portalUrl);
        $this->get($download)->assertOk();

        $foreign = TenantMembership::factory()->create();
        $foreign->tenant->update(['slug' => 'ui-preview-'.Str::lower(Str::random(12))]);
        $this->get(route('portal.download', ['tenant' => $foreign->tenant->slug, 'revision' => $revision->id]))->assertNotFound();

        $this->activate($this->member);
        $manager->disable($this->member->user, $customer, $linkA->id, $linkA->access_version);
        $this->get($download)->assertNotFound();
        // Even if this same user is reactivated, the old session selection
        // cannot become valid again without authenticating anew.
        $this->activate($this->member);
        $reactivate = parse_url($manager->issue($this->member->user, $customer, 'Cliente fictício', $email), PHP_URL_FRAGMENT);
        $this->post($claim, ['token' => $reactivate, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertOk();
        $this->get($download)->assertNotFound();
        $this->get($portalUrl)->assertRedirect(route('portal.login', ['tenant' => $tenant->slug]));
        $this->assertFalse(Auth::guard('portal')->check());
    }

    public function test_portal_invite_expiry_revocation_and_reissue_preserve_the_single_active_link(): void
    {
        $tenant = $this->member->tenant;
        $tenant->update(['slug' => 'ui-preview-'.Str::lower(Str::random(12))]);
        $this->activate($this->member);
        $customer = Customer::query()->findOrFail($this->item->customer_id);
        $manager = app(ManageCustomerPortal::class);
        $email = 'portal-'.Str::random(12).'@example.test';
        $password = 'SenhaFicticia#2026';
        $claim = route('portal.claim', ['tenant' => $tenant->slug]);
        $first = parse_url($manager->issue($this->member->user, $customer, 'Conta fictícia', $email), PHP_URL_FRAGMENT);
        $second = parse_url($manager->issue($this->member->user, $customer, 'Conta fictícia', $email), PHP_URL_FRAGMENT);
        $this->post($claim, ['token' => $first, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertStatus(422);
        $this->travel(31)->minutes();
        $this->post($claim, ['token' => $second, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertStatus(422);
        $this->activate($this->member);
        $third = parse_url($manager->issue($this->member->user, $customer, 'Conta fictícia', $email), PHP_URL_FRAGMENT);
        $manager->revokeInvite($this->member->user, $customer, $customer->portalInvites()->latest('id')->firstOrFail()->id);
        $this->post($claim, ['token' => $third, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertStatus(422);
        $this->assertFalse(User::where('email', $email)->exists());
        $this->activate($this->member);
        $fourth = parse_url($manager->issue($this->member->user, $customer, 'Conta fictícia', $email), PHP_URL_FRAGMENT);
        $this->post($claim, ['token' => $fourth, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertOk();
        $this->activate($this->member);
        $link = $customer->portalUsers()->sole();
        $secondIdentity = User::factory()->create();
        try {
            DB::table('customer_portal_users')->insert([
                'tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'user_id' => $secondIdentity->id,
                'status' => 'active', 'activated_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->fail('The database accepted two active portal accounts for one customer');
        } catch (QueryException $failure) {
            $this->assertStringContainsString('portal_one_active_uq', $failure->getMessage());
        }
        $manager->disable($this->member->user, $customer, $link->id, $link->access_version);
        $new = parse_url($manager->issue($this->member->user, $customer, 'Conta fictícia', $email), PHP_URL_FRAGMENT);
        $this->post($claim, ['token' => $new, 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertOk();
        $this->activate($this->member);
        $reactivated = $customer->portalUsers()->sole();
        $this->assertSame($link->id, $reactivated->id);
        $this->assertSame($link->access_version + 2, $reactivated->access_version);
        $this->assertSame('active', $reactivated->status);
    }

    public function test_pending_discrepancy_and_revoked_signer_prevent_publication(): void
    {
        Storage::fake('private');
        Queue::fake();
        $certificate = $this->approveNumberedCertificate();
        $revision = $certificate->workingRevision()->sole();
        $publisher = $this->reviewer(PermissionKey::CertificatesPublish);
        $item = $this->item;
        $item->discrepancies()->create([
            'customer_id' => $item->customer_id, 'work_order_id' => $item->work_order_id,
            'reference_revision_id' => $item->reference_work_order_revision_id, 'planned_item_id' => $item->planned_item_id,
            'kind' => 'other', 'dedupe_key' => hash('sha256', 'test-publication'), 'detected_at' => now(), 'detected_by_membership_id' => $this->member->id,
            'description' => 'Divergência fictícia ainda sem avaliação',
        ]);
        $this->activate($publisher);
        $publish = app(PublishCertificateRevision::class);
        try {
            $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
            $this->fail('Publication with applicable discrepancy accepted');
        } catch (ValidationException $failure) {
            $this->assertStringContainsString('divergências', $failure->errors()['publication'][0]);
        }
        $this->assertSame(0, CertificatePublicationRequest::query()->count());
        $this->assertSame('approved', $revision->refresh()->status);
        $this->activate($this->member);
        $authorization = TechnicalAuthorization::query()->findOrFail($revision->approvedEvent->technical_authorization_id);
        app(ManageTechnicalAuthorization::class)->revoke($this->member->user, $authorization);
        $this->activate($publisher);
        try {
            $publish->request($publisher->user, $certificate, $revision->workflowFingerprint());
            $this->fail('Publication with revoked authorization accepted');
        } catch (ValidationException $failure) {
            $this->assertStringContainsString('autorização técnica', $failure->errors()['publication'][0]);
        }
        $this->assertSame(0, CertificatePublicationRequest::query()->count());
    }

    public function test_failed_numbered_candidate_render_preserves_reserved_identity_for_retry(): void
    {
        Storage::fake('private');
        $certificate = $this->completeDraft();
        $this->mock(PdfRenderer::class, fn ($mock) => $mock->shouldReceive('renderCertificateDraft')->once()->andThrow(new \RuntimeException('Falha fictícia de renderização.')));
        try {
            app(ReviewCertificate::class)->submit($this->member->user, $certificate, $certificate->workingRevision()->sole()->workflowFingerprint());
            $this->fail('Failed renderer accepted');
        } catch (\RuntimeException $failure) {
            $this->assertSame('Falha fictícia de renderização.', $failure->getMessage());
        }
        $revision = $certificate->workingRevision()->sole();
        $numberId = $certificate->refresh()->document_number_id;
        $this->assertNotNull($numberId);
        $this->assertNotNull($revision->public_token);
        $this->assertSame('draft', $revision->status);
        $this->assertNull($revision->candidate_file_id);
        $this->assertSame(0, $revision->files()->count());
        $token = $revision->public_token;
        $count = DocumentNumber::query()->count();
        app()->forgetInstance(PdfRenderer::class);
        $revision = app(ReviewCertificate::class)->submit($this->member->user, $certificate, $revision->workflowFingerprint());
        $this->assertSame('awaiting_approval', $revision->status);
        $this->assertSame($token, $revision->public_token);
        $this->assertSame($numberId, $certificate->refresh()->document_number_id);
        $this->assertSame($count, DocumentNumber::query()->count());
    }
}
