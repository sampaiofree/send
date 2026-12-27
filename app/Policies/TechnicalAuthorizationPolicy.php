<?php

namespace App\Policies;

use App\Enums\PermissionKey;
use App\Models\Service;
use App\Models\TechnicalAuthorization;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;

class TechnicalAuthorizationPolicy
{
    public function __construct(private PermissionResolver $permissions, private TenantContext $context) {}

    public function viewAny(User $actor): bool
    {
        return $this->permissions->allows($actor, PermissionKey::TechnicalAuthorizationsManage);
    }

    public function view(User $actor, TechnicalAuthorization $authorization): bool
    {
        $membership = $this->permissions->activeMembership($actor);

        return $membership !== null && $authorization->tenant_id === $membership->tenant_id && $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor) && ! $this->context->tenant()->usesProfileCertificateApproval();
    }

    public function grant(User $actor, TenantMembership $target, Service $service): bool
    {
        $membership = $this->permissions->activeMembership($actor);

        return $membership !== null
            && $target->tenant_id === $membership->tenant_id
            && $service->tenant_id === $membership->tenant_id
            && $target->id !== $membership->id
            && $this->create($actor)
            && TenantMembership::query()->authorizedFor($target->user)->whereKey($target->id)->exists()
            && Service::query()->whereKey($service->id)->exists();
    }

    public function revoke(User $actor, TechnicalAuthorization $authorization): bool
    {
        return $this->create($actor) && $this->view($actor, $authorization);
    }
}
