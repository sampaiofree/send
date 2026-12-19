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

    public function viewAny(User $actor): bool
    {
        return $this->permissions->activeMembership($actor) !== null && PressureGaugeTemplate::available()
            && array_intersect($this->permissions->effectiveKeys($actor), [
                PermissionKey::CertificatesDraft->value, PermissionKey::CertificatesReview->value,
                PermissionKey::CertificatesApprove->value, PermissionKey::CertificatesPublish->value, PermissionKey::CertificatesRevise->value, PermissionKey::CertificatesCancel->value,
            ]) !== [];
    }

    public function view(User $actor, Certificate $certificate): bool
    {
        return $this->viewAny($actor) && $certificate->tenant_id === $this->context->tenantId();
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor) && $this->permissions->allows($actor, PermissionKey::CertificatesDraft);
    }

    public function update(User $actor, Certificate $certificate): bool
    {
        return $this->view($actor, $certificate) && $this->create($actor) && $certificate->draft()->exists();
    }

    public function submit(User $actor, Certificate $certificate): bool
    {
        return $this->view($actor, $certificate) && $this->create($actor);
    }

    public function review(User $actor, Certificate $certificate): bool
    {
        return $this->view($actor, $certificate) && $this->permissions->allows($actor, PermissionKey::CertificatesReview);
    }

    public function approve(User $actor, Certificate $certificate): bool
    {
        if (! $this->view($actor, $certificate) || ! $this->permissions->allows($actor, PermissionKey::CertificatesApprove)) {
            return false;
        }

        $revision = $certificate->workingRevision;
        $service = $certificate->item?->service;

        return $revision && $service && Gate::forUser($actor)->allows(PermissionKey::CertificatesApprove->value, [$service, TechnicalClassification::from($revision->classification)]);
    }

    public function returnForCorrection(User $actor, Certificate $certificate): bool
    {
        return $this->view($actor, $certificate) && ($this->review($actor, $certificate) || $this->permissions->allows($actor, PermissionKey::CertificatesApprove));
    }

    public function reopen(User $actor, Certificate $certificate): bool
    {
        return $this->submit($actor, $certificate);
    }

    public function publish(User $actor, Certificate $certificate): bool
    {
        return $this->view($actor, $certificate) && $this->permissions->allows($actor, PermissionKey::CertificatesPublish);
    }

    public function revise(User $actor, Certificate $certificate): bool
    {
        return $this->view($actor, $certificate) && $this->permissions->allows($actor, PermissionKey::CertificatesRevise);
    }

    public function cancel(User $actor, Certificate $certificate): bool
    {
        return $this->view($actor, $certificate) && $this->permissions->allows($actor, PermissionKey::CertificatesCancel);
    }

    public function delete(User $actor, Certificate $certificate): bool
    {
        return false;
    }
}
