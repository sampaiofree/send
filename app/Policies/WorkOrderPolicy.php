<?php

namespace App\Policies;

use App\Enums\PermissionKey;
use App\Enums\WorkOrderStatus;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;

class WorkOrderPolicy
{
    public function __construct(private PermissionResolver $permissions, private TenantContext $context) {}

    private function available(User $actor): bool
    {
        return $this->permissions->activeMembership($actor) !== null && (app()->runningUnitTests() ||
            (app()->environment('local') && config('ui.preview_enabled') && str_starts_with($this->context->tenant()->slug, 'ui-preview-')));
    }

    public function viewAny(User $actor): bool
    {
        return $this->available($actor) && array_intersect($this->permissions->effectiveKeys($actor), [PermissionKey::WorkOrdersManage->value, PermissionKey::WorkOrdersRelease->value, PermissionKey::WorkOrdersRevise->value, PermissionKey::WorkOrdersReconcile->value, PermissionKey::WorkOrdersClose->value, PermissionKey::WorkOrdersCancel->value, PermissionKey::ExecutionsRecord->value, PermissionKey::CustodyRecord->value]) !== [];
    }

    public function view(User $actor, WorkOrder $order): bool
    {
        return $this->viewAny($actor) && $order->tenant_id === $this->context->tenantId()
            && ($order->current_released_revision_id || $this->canViewDrafts($actor));
    }

    public function canViewDrafts(User $actor): bool
    {
        return $this->available($actor) && array_intersect($this->permissions->effectiveKeys($actor), [PermissionKey::WorkOrdersManage->value, PermissionKey::WorkOrdersRelease->value, PermissionKey::CustodyRecord->value]) !== [];
    }

    public function recordExecution(User $actor, WorkOrder $order): bool
    {
        return $this->view($actor, $order)
            && in_array($order->operational_status, [WorkOrderStatus::Open, WorkOrderStatus::InProgress], true)
            && $this->permissions->allows($actor, PermissionKey::ExecutionsRecord);
    }

    public function receive(User $actor, WorkOrder $order): bool
    {
        return $this->recordCustody($actor, $order) && $order->operational_status !== WorkOrderStatus::Cancelled && (! $order->operational_status->isBeforeRelease()
            || $order->origin === 'proposal');
    }

    public function cancel(User $actor, WorkOrder $order): bool
    {
        return $this->view($actor, $order)
            && in_array($order->operational_status, [WorkOrderStatus::AwaitingOpening, WorkOrderStatus::Planning, WorkOrderStatus::Open, WorkOrderStatus::InProgress], true)
            && $this->permissions->allows($actor, PermissionKey::WorkOrdersCancel);
    }

    public function recordCustody(User $actor, WorkOrder $order): bool
    {
        return $this->view($actor, $order)
            && in_array($order->operational_status, [WorkOrderStatus::AwaitingOpening, WorkOrderStatus::Planning, WorkOrderStatus::Open, WorkOrderStatus::InProgress, WorkOrderStatus::Cancelled], true)
            && $this->permissions->allows($actor, PermissionKey::CustodyRecord);
    }

    public function reconcile(User $actor, WorkOrder $order): bool
    {
        return $this->view($actor, $order)
            && in_array($order->operational_status, [WorkOrderStatus::Open, WorkOrderStatus::InProgress], true)
            && $this->permissions->allows($actor, PermissionKey::WorkOrdersReconcile);
    }

    public function close(User $actor, WorkOrder $order): bool
    {
        return $this->view($actor, $order)
            && in_array($order->operational_status, [WorkOrderStatus::Open, WorkOrderStatus::InProgress, WorkOrderStatus::Completed], true)
            && $this->permissions->allows($actor, PermissionKey::WorkOrdersClose);
    }

    public function revise(User $actor, WorkOrder $order): bool
    {
        return $this->view($actor, $order)
            && in_array($order->operational_status, [WorkOrderStatus::Open, WorkOrderStatus::InProgress], true)
            && $this->permissions->allows($actor, PermissionKey::WorkOrdersRevise);
    }

    public function releaseRevision(User $actor, WorkOrder $order): bool
    {
        return $this->view($actor, $order)
            && in_array($order->operational_status, [WorkOrderStatus::Open, WorkOrderStatus::InProgress], true)
            && $this->permissions->allows($actor, PermissionKey::WorkOrdersRelease);
    }

    public function create(User $actor): bool
    {
        // RN-OS-002: only the first acceptance can create an order.
        return false;
    }

    private function manage(User $actor): bool
    {
        return $this->available($actor) && $this->permissions->allows($actor, PermissionKey::WorkOrdersManage);
    }

    public function startPlanning(User $actor, WorkOrder $order): bool
    {
        return $this->manage($actor) && $order->tenant_id === $this->context->tenantId()
            && $order->operational_status === WorkOrderStatus::AwaitingOpening;
    }

    public function update(User $actor, WorkOrder $order): bool
    {
        return $this->manage($actor) && $order->tenant_id === $this->context->tenantId() && $order->operational_status === WorkOrderStatus::Planning;
    }

    public function release(User $actor, WorkOrder $order): bool
    {
        return $this->available($actor) && $order->tenant_id === $this->context->tenantId() && in_array($order->operational_status, [WorkOrderStatus::Planning, WorkOrderStatus::Open, WorkOrderStatus::InProgress], true) && $this->permissions->allows($actor, PermissionKey::WorkOrdersRelease);
    }

    public function assign(User $actor): bool
    {
        return $this->manage($actor) && $this->permissions->allows($actor, PermissionKey::WorkOrdersAssign);
    }

    public function delete(User $actor, WorkOrder $order): bool
    {
        return false;
    }
}
