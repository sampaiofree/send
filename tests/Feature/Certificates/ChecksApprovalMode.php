<?php

namespace Tests\Feature\Certificates;

use App\Actions\Authorization\ChangeCertificateApprovalMode;
use App\Actions\Certificates\PublishCertificateRevision;
use App\Actions\Certificates\ReviewCertificate;
use App\Actions\Platform\DefineTenantOwner;
use App\Enums\PermissionKey;
use App\Enums\TechnicalClassification;
use App\Models\Certificate;
use App\Models\User;
use App\Services\Authorization\TechnicalAuthorizationResolver;
use App\Services\Certificates\CertificateWorkQueue;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

trait ChecksApprovalMode
{
    private function defineApprovalOwner(): void
    {
        app(TenantContext::class)->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $this->member->tenant, $this->member->id, 'Empresa fictícia', 'password');
        $this->activate($this->member);
    }

    private function changeApprovalMode(string $mode): int
    {
        $action = app(ChangeCertificateApprovalMode::class);
        $actor = $this->member->user;
        $impact = $action->preview($actor, $mode);
        $action->execute($actor, $mode, $impact['token']);

        return $impact['approvals'];
    }

    public function test_mode_change_keeps_the_checked_pdf_cancels_queued_publication_and_requires_new_approval(): void
    {
        Storage::fake('private');
        Queue::fake();
        $certificate = $this->approveNumberedCertificate();
        $revision = $certificate->workingRevision;
        $approval = $revision->approvedEvent;
        $this->assertSame('service', $approval->authorization_snapshot['mode']);
        $legacy = clone $approval;
        $legacy->authorization_snapshot = array_diff_key($approval->authorization_snapshot, array_flip(['mode', 'version', 'permission', 'acting_role_id']));
        $resolver = app(TechnicalAuthorizationResolver::class);
        $this->assertTrue($resolver->recordedStillValid($legacy, $this->item->service, TechnicalClassification::NonAccredited));
        $this->defineApprovalOwner();
        $actor = $this->member->user;
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($actor, $certificate, $revision->workflowFingerprint());
        $this->assertSame(1, $this->changeApprovalMode('profile'));
        $publish->process($actor, $request->id, $request->request_key);
        $this->assertSame('failed', $request->refresh()->status);
        $checked = $revision->fresh();
        $this->assertSame('awaiting_approval', $checked->status);
        $this->assertNull($checked->approved_event_id);
        $this->assertSame($revision->checked_event_id, $checked->checked_event_id);
        $this->assertSame($revision->candidate_file_id, $checked->candidate_file_id);
        $this->assertSame(1, $checked->reviewEvents()->where('event_type', 'approval_invalidated')->count());
        $this->assertTrue(CertificateWorkQueue::filterWorkflow(Certificate::query(), 'my_approval', $actor)->whereKey($certificate->id)->exists());
        $approved = app(ReviewCertificate::class)->approve($actor, $certificate, $checked->workflowFingerprint());
        $this->assertNull($approved->approvedEvent->technical_authorization_id);
        $this->assertSame(2, $approved->approvedEvent->authorization_snapshot['version']);
        $this->assertSame('profile', $approved->approvedEvent->authorization_snapshot['mode']);
        $this->assertSame($approval->pdf_sha256, $approved->approvedEvent->pdf_sha256);
        $second = $publish->request($actor, $certificate, $approved->workflowFingerprint());
        $publish->process($actor, $second->id, $second->request_key);
        $this->assertSame('published', $approved->refresh()->status);
        $this->assertSame(0, $this->changeApprovalMode('service'));
        $this->assertSame($approved->getAttributes(), $approved->fresh()->getAttributes());
        $this->assertFalse($resolver->recordedStillValid($legacy, $this->item->service, TechnicalClassification::NonAccredited));
    }

    public function test_same_professional_can_prepare_check_approve_and_publish_with_current_profile_permissions(): void
    {
        Storage::fake('private');
        Queue::fake();
        $this->defineApprovalOwner();
        $this->changeApprovalMode('profile');
        $actor = $this->member->user;
        $role = $this->roleWith([PermissionKey::CertificatesDraft, PermissionKey::CertificatesReview, PermissionKey::CertificatesApprove,
            PermissionKey::CertificatesPublish, PermissionKey::AssetsManage, PermissionKey::ExecutionsRecord]);
        app(TenantContext::class)->activate($actor, $this->member->tenant, $role->id);
        $certificate = $this->completeDraft();
        $review = app(ReviewCertificate::class);
        $submitted = $review->submit($actor, $certificate, $certificate->workingRevision->workflowFingerprint());
        $checked = $review->check($actor, $certificate, $submitted->workflowFingerprint());
        $approved = $review->approve($actor, $certificate, $checked->workflowFingerprint());
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($actor, $certificate, $approved->workflowFingerprint());
        $publish->process($actor, $request->id, $request->request_key);
        $this->assertSame('published', $approved->refresh()->status);
        $this->assertSame([$this->member->id], $approved->reviewEvents()->distinct()->pluck('actor_membership_id')->all());
        $this->assertSame($role->id, $approved->approvedEvent->authorization_snapshot['acting_role_id']);
        $this->activate($this->member);
        $role->update(['active' => false]);
        $this->assertFalse(app(TechnicalAuthorizationResolver::class)->recordedStillValid($approved->approvedEvent, $this->item->service, TechnicalClassification::NonAccredited));
    }

    public function test_profile_approval_cannot_be_published_after_approver_loses_permission(): void
    {
        Storage::fake('private');
        Queue::fake();
        $this->defineApprovalOwner();
        $this->changeApprovalMode('profile');
        $actor = $this->member->user;
        $certificate = $this->completeDraft();
        $review = app(ReviewCertificate::class);
        $submitted = $review->submit($actor, $certificate, $certificate->workingRevision->workflowFingerprint());
        $checked = $review->check($actor, $certificate, $submitted->workflowFingerprint());
        $employee = $this->reviewer(PermissionKey::CertificatesApprove);
        $this->activate($employee);
        $approved = $review->approve($employee->user, $certificate, $checked->workflowFingerprint());
        $this->activate($this->member);
        $publish = app(PublishCertificateRevision::class);
        $request = $publish->request($actor, $certificate, $approved->workflowFingerprint());
        $employee->roleAssignments()->sole()->role->update(['active' => false]);
        $publish->process($actor, $request->id, $request->request_key);
        $this->assertSame('failed', $request->refresh()->status);
        $this->assertSame('approved', $approved->refresh()->status);
    }
}
