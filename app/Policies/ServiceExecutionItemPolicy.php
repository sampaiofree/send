<?php

namespace App\Policies;

use App\Enums\ExecutionItemStatus;
use App\Enums\PermissionKey;
use App\Enums\WorkOrderStatus;
use App\Models\ServiceExecutionItem;
use App\Models\User;
use App\Services\Tenancy\TenantContext;

class ServiceExecutionItemPolicy
{
    public function __construct(private TenantContext $context) {}

    public function view(User $actor, ServiceExecutionItem $item): bool
    {
        return $item->tenant_id === $this->context->tenantId() && $item->execution && $actor->can('view', $item->execution);
    }

    public function record(User $actor, ServiceExecutionItem $item): bool
    {
        return $this->view($actor, $item) && $actor->can('recordExecution', $item->execution->workOrder)
            && (! $item->status->final() || ! $item->certificates()->exists()
                || ($item->status === ExecutionItemStatus::Performed && $item->certificates()
                    ->whereHas('draft', fn ($revision) => $revision->where('revision_no', 0))->exists()))
            && ! $item->queued && $item->status !== ExecutionItemStatus::Cancelled && $item->responsible_membership_id === $this->context->membership()->id;
    }

    public function claim(User $actor, ServiceExecutionItem $item): bool
    {
        return $item->queued && $this->view($actor, $item) && $actor->can('recordExecution', $item->execution->workOrder);
    }

    public function reclaim(User $actor, ServiceExecutionItem $item): bool
    {
        return ! $item->queued && $item->status === ExecutionItemStatus::InProgress && $this->view($actor, $item)
            && in_array($item->execution->workOrder->operational_status, [WorkOrderStatus::Open, WorkOrderStatus::InProgress], true)
            && $actor->can(PermissionKey::WorkOrdersAssign->value);
    }
}
