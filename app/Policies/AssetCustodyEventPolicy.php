<?php

namespace App\Policies;

use App\Enums\PermissionKey;
use App\Models\AssetCustodyEvent;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;

class AssetCustodyEventPolicy
{
    public function __construct(private TenantContext $context, private PermissionResolver $permissions) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('viewAny', WorkOrder::class);
    }

    public function view(User $actor, AssetCustodyEvent $event): bool
    {
        return $event->tenant_id === $this->context->tenantId() && $event->workOrder && $actor->can('view', $event->workOrder);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor) && $this->permissions->allows($actor, PermissionKey::CustodyRecord);
    }

    public function record(User $actor, AssetCustodyEvent $event): bool
    {
        return $this->view($actor, $event) && $actor->can('recordCustody', $event->workOrder);
    }
}
