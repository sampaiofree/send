<?php

namespace App\Policies;

use App\Enums\PermissionKey;
use App\Models\ServiceExecution;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;

class ServiceExecutionPolicy
{
    public function __construct(private TenantContext $context, private PermissionResolver $permissions) {}

    public function view(User $actor, ServiceExecution $execution): bool
    {
        return $execution->tenant_id === $this->context->tenantId()
            && $execution->workOrder && $actor->can('view', $execution->workOrder);
    }

    public function record(User $actor, ServiceExecution $execution): bool
    {
        return $this->view($actor, $execution) && $actor->can('recordExecution', $execution->workOrder)
            && ($execution->responsible_membership_id === $this->context->membership()->id
                || $this->permissions->allows($actor, PermissionKey::WorkOrdersAssign));
    }
}
