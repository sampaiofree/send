<?php

namespace App\Policies;

use App\Enums\PermissionKey;
use App\Enums\TechnicalClassification;
use App\Models\Certificate;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;
use App\Services\Certificates\PressureGaugeTemplate;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;

class CertificatePolicy
{
    public function __construct(private PermissionResolver $permissions, private TenantContext $context) {}

    public function importExisting(User $actor): bool
    {
        return $this->permissions->allows($actor, PermissionKey::CertificatesImportExisting);
    }

    public function viewAny(User $actor): bool
    {
        return $this->permissions->activeMembership($actor) !== null
            && array_intersect($this->permissions->effectiveKeys($actor), [
                PermissionKey::CertificatesDraft->value, PermissionKey::CertificatesAssign->value, PermissionKey::CertificatesReview->value,
                PermissionKey::CertificatesApprove->value, PermissionKey::CertificatesPublish->value, PermissionKey::CertificatesRevise->value, PermissionKey::CertificatesCancel->value,
            ]) !== [];
    }

    public function view(User $actor, Certificate $certificate): bool
    {
        return $certificate->tenant_id === $this->context->tenantId()
            && ($this->viewAny($actor) || ($certificate->origin === 'archive' && $this->importExisting($actor)));
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor) && $this->permissions->allows($actor, PermissionKey::CertificatesDraft);
    }

    public function update(User $actor, Certificate $certificate): bool
    {
        return $this->submit($actor, $certificate) && $certificate->workingRevision->status === 'draft';
    }

    public function submit(User $actor, Certificate $certificate): bool
    {
        return $certificate->origin !== 'archive' && $this->view($actor, $certificate) && $this->create($actor)
            && $certificate->workingRevision?->drafter_membership_id === $this->context->membership()->id;
    }

    public function claimDraft(User $actor, Certificate $certificate): bool
    {
        return $certificate->origin !== 'archive' && $this->view($actor, $certificate) && $this->create($actor)
            && $certificate->workingRevision?->status === 'draft' && ! $certificate->workingRevision->drafter_membership_id;
    }

    public function releaseDraft(User $actor, Certificate $certificate): bool
    {
        return $this->update($actor, $certificate);
    }

    public function transferDraft(User $actor, Certificate $certificate): bool
    {
        return $certificate->origin !== 'archive' && $this->view($actor, $certificate)
            && $this->permissions->allows($actor, PermissionKey::CertificatesAssign)
            && in_array($certificate->workingRevision?->status, ['draft', 'returned'], true);
    }

    public function requestTechnicalCorrection(User $actor, Certificate $certificate): bool
    {
        return $this->update($actor, $certificate) && $certificate->workingRevision->revision_no === 0
            && $certificate->item && ! $certificate->item->technicalCorrectionReason();
    }

    public function review(User $actor, Certificate $certificate): bool
    {
        return $certificate->origin !== 'archive' && $this->view($actor, $certificate) && $this->permissions->allows($actor, PermissionKey::CertificatesReview);
    }

    public function approve(User $actor, Certificate $certificate): bool
    {
        if ($certificate->origin === 'archive' || ! $this->view($actor, $certificate) || ! $this->permissions->allows($actor, PermissionKey::CertificatesApprove)) {
            return false;
        }

        $revision = $certificate->workingRevision;
        $service = $certificate->item?->service;

        return $revision && $service && Gate::forUser($actor)->allows(PermissionKey::CertificatesApprove->value, [$service, TechnicalClassification::from($revision->classification)]);
    }

    public function returnForCorrection(User $actor, Certificate $certificate): bool
    {
        return $certificate->origin !== 'archive' && $this->view($actor, $certificate) && ($this->review($actor, $certificate) || $this->permissions->allows($actor, PermissionKey::CertificatesApprove));
    }

    public function reopen(User $actor, Certificate $certificate): bool
    {
        return $this->submit($actor, $certificate);
    }

    public function publish(User $actor, Certificate $certificate): bool
    {
        return $this->view($actor, $certificate) && $this->permissions->allows($actor, PermissionKey::CertificatesPublish);
    }

    public function printLabel(User $actor, Certificate $certificate): bool
    {
        if ($certificate->origin !== 'internal' || $certificate->document_kind !== 'certificate'
            || ! $certificate->current_published_revision_id || ! $this->view($actor, $certificate)
            || ! $this->permissions->allows($actor, PermissionKey::CertificatesPrintLabel)) {
            return false;
        }

        $revision = $certificate->publishedRevision;

        return $revision?->id === $certificate->current_published_revision_id
            && $revision->certificate_id === $certificate->id && $revision->customer_id === $certificate->customer_id
            && $revision->tenant_id === $certificate->tenant_id && $revision->origin === 'internal'
            && $revision->status === 'published' && $revision->generation_mode === 'native'
            && $revision->template?->classification === $revision->classification
            && $revision->template->template_key === PressureGaugeTemplate::keyForClassification($revision->classification)
            && PressureGaugeTemplate::isNumbered($revision->template);
    }

    public function revise(User $actor, Certificate $certificate): bool
    {
        return $certificate->origin !== 'archive' && $this->view($actor, $certificate) && $this->permissions->allows($actor, PermissionKey::CertificatesRevise);
    }

    public function cancel(User $actor, Certificate $certificate): bool
    {
        return $certificate->origin !== 'archive' && $this->view($actor, $certificate) && $this->permissions->allows($actor, PermissionKey::CertificatesCancel);
    }

    public function delete(User $actor, Certificate $certificate): bool
    {
        return false;
    }
}
