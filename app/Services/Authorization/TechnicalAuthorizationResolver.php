<?php

namespace App\Services\Authorization;

use App\Enums\PermissionKey;
use App\Enums\TechnicalClassification;
use App\Models\CertificateReviewEvent;
use App\Models\Service;
use App\Models\TechnicalAuthorization;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;

final class TechnicalAuthorizationResolver
{
    public function __construct(
        private PermissionResolver $permissions,
        private TenantContext $context,
    ) {}

    public function current(User $actor, Service $service, TechnicalClassification $classification): ?TechnicalAuthorization
    {
        $membership = $this->permissions->activeMembership($actor);

        if (! $membership || $service->tenant_id !== $membership->tenant_id
            || ! Service::query()->whereKey($service->getKey())->exists()) {
            return null;
        }

        return $this->validQuery($membership, $service, $classification)->orderByDesc('valid_from')->orderByDesc('id')->first();
    }

    /** The Gate and the approval event must use the same authority for this document. */
    public function approvalSnapshot(User $actor, Service $service, TechnicalClassification $classification): ?array
    {
        if (! $this->permissions->allows($actor, PermissionKey::CertificatesApprove)) {
            return null;
        }

        $tenant = $this->context->tenant();
        $snapshot = [
            'mode' => $tenant->certificate_approval_mode,
            'version' => $tenant->certificate_approval_version,
            'permission' => PermissionKey::CertificatesApprove->value,
            'acting_role_id' => $this->context->actingRoleId(),
            'tenant_user_id' => $this->context->membership()->id,
            'service_id' => $service->id,
            'classification' => $classification->value,
        ];
        if ($tenant->usesProfileCertificateApproval()) {
            return $service->tenant_id === $tenant->id && Service::query()->whereKey($service->id)->exists() ? $snapshot : null;
        }

        $authorization = $this->current($actor, $service, $classification);

        return $authorization ? $snapshot + $authorization->only([
            'id', 'valid_from', 'valid_until', 'scope_notes', 'granted_by_membership_id', 'evidence_file_id',
        ]) : null;
    }

    public function recordedStillValid(CertificateReviewEvent $approval, Service $service, TechnicalClassification $classification): bool
    {
        $tenant = $this->context->tenant();
        $snapshot = $approval->authorization_snapshot ?? [];
        // Before company-level configuration, every approval required a service grant.
        if (! array_key_exists('mode', $snapshot) && ! array_key_exists('version', $snapshot) && $approval->technical_authorization_id !== null) {
            $snapshot += ['mode' => 'service', 'version' => 1, 'permission' => PermissionKey::CertificatesApprove->value];
        }

        if ($approval->tenant_id !== $tenant->id || $service->tenant_id !== $tenant->id
            || ($snapshot['mode'] ?? null) !== $tenant->certificate_approval_mode
            || ($snapshot['version'] ?? null) !== $tenant->certificate_approval_version
            || ($snapshot['permission'] ?? null) !== PermissionKey::CertificatesApprove->value
            || ($snapshot['tenant_user_id'] ?? null) !== $approval->actor_membership_id
            || ($snapshot['service_id'] ?? null) !== $service->id
            || ($snapshot['classification'] ?? null) !== $classification->value
            || ! $this->permissions->allowsRecordedApproval($approval->actor, $snapshot['acting_role_id'] ?? null)) {
            return false;
        }

        if ($tenant->usesProfileCertificateApproval()) {
            return $approval->technical_authorization_id === null;
        }

        return $approval->technical_authorization_id !== null
            && ($snapshot['id'] ?? null) === $approval->technical_authorization_id
            && $this->validQuery($approval->actor, $service, $classification)->whereKey($approval->technical_authorization_id)->exists();
    }

    public function eligibleApprovals(User $actor): Builder
    {
        $membership = $this->permissions->activeMembership($actor);
        if (! $membership || ! $this->permissions->allows($actor, PermissionKey::CertificatesApprove)) {
            return TechnicalAuthorization::query()->whereRaw('1 = 0');
        }

        return $this->validMembershipQuery($membership);
    }

    private function validQuery(TenantMembership $membership, Service $service, TechnicalClassification $classification): Builder
    {
        return $this->validMembershipQuery($membership)->where('service_id', $service->getKey())->where('classification', $classification);
    }

    private function validMembershipQuery(TenantMembership $membership): Builder
    {
        $today = now($this->context->tenant()->timezone)->toDateString();

        return TechnicalAuthorization::query()
            ->where('tenant_user_id', $membership->id)
            ->where('valid_from', '<=', $today)
            ->where(fn (Builder $query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', $today))
            ->whereNull('revoked_at')
            // PV-03: additional free-text restrictions require a homologated
            // evaluation procedure. They cannot automatically authorize approval.
            ->where(fn (Builder $query) => $query->whereNull('scope_notes')->orWhere('scope_notes', ''));
    }
}
