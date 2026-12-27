<?php

namespace App\Policies;

use App\Enums\PermissionKey;
use App\Models\Customer;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;
use App\Services\Portal\PortalAccess;
use App\Services\Tenancy\TenantContext;

class CustomerPolicy
{
    public function __construct(private PermissionResolver $permissions) {}

    public function viewAny(User $actor): bool
    {
        return $this->permissions->allows($actor, PermissionKey::CustomersManage);
    }

    public function viewMetrics(User $actor): bool
    {
        return $this->viewAny($actor) && $this->permissions->allows($actor, PermissionKey::CustomersViewRetention);
    }

    public function view(User $actor, Customer $customer): bool
    {
        $membership = $this->permissions->activeMembership($actor);

        return $membership !== null && $customer->tenant_id === $membership->tenant_id && $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function update(User $actor, Customer $customer): bool
    {
        return $this->view($actor, $customer);
    }

    public function delete(User $actor, Customer $customer): bool
    {
        return false;
    }

    public function managePortal(User $actor, Customer $customer): bool
    {
        return $this->update($actor, $customer) && PortalAccess::available(app(TenantContext::class)->tenant());
    }
}
