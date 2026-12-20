<?php

namespace App\Policies;

use App\Enums\PermissionKey;
use App\Models\AssetCustodyEvent;
use App\Models\CustodyHistory;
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
        if ($event->tenant_id !== $this->context->tenantId()) {
            return false;
        }
        $history = $event instanceof CustodyHistory ? $event : CustodyHistory::query()->find($event->id);

        return $history && ($history->workOrder
            ? $actor->can('view', $history->workOrder)
            : $actor->can('recordCustody', $history->customerRequest));
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor) && $this->permissions->allows($actor, PermissionKey::CustodyRecord);
    }

    public function record(User $actor, AssetCustodyEvent $event): bool
    {
        if ($event->tenant_id !== $this->context->tenantId()) {
            return false;
        }
        $history = $event instanceof CustodyHistory ? $event : CustodyHistory::query()->find($event->id);

        return $history && $actor->can('recordCustody', $history->context());
    }
}
