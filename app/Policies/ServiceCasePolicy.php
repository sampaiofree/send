<?php

namespace App\Policies;

use App\Models\ServiceCase;
use App\Models\User;
use App\Services\ServiceCases\CaseAccess;
use App\Services\Tenancy\TenantContext;

class ServiceCasePolicy
{
    public function viewAny(User $actor): bool
    {
        $access = new CaseAccess($actor);

        return ($access->requests || $access->commercial || $access->orders) && ServiceCase::navigation();
    }

    public function view(User $actor, ServiceCase $case): bool
    {
        return $this->viewAny($actor) && $case->tenant_id === app(TenantContext::class)->tenantId()
            && (new CaseAccess($actor))->visible(ServiceCase::query())->whereKey($case->id)->exists();
    }

    public function create(User $actor): bool
    {
        return false;
    }

    public function update(User $actor, ServiceCase $case): bool
    {
        return false;
    }

    public function delete(User $actor, ServiceCase $case): bool
    {
        return false;
    }
}
