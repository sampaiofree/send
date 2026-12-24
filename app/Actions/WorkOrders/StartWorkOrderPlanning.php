<?php

namespace App\Actions\WorkOrders;

use App\Enums\WorkOrderStatus;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class StartWorkOrderPlanning
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit) {}

    public function execute(User $actor, WorkOrder $record): WorkOrder
    {
        return $this->transaction->run(function () use ($actor, $record) {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->id);
            $gate = Gate::forUser($actor);
            $gate->authorize('view', $order);
            if ($order->operational_status !== WorkOrderStatus::AwaitingOpening) {
                throw ValidationException::withMessages(['order' => 'A OS já saiu da fila de abertura. Atualize a ficha para consultar a situação atual.']);
            }
            $gate->authorize('startPlanning', $order);
            $acceptance = $order->latestCommercialAcceptance()->first();
            if ($acceptance?->decision->decision !== 'approved' || $acceptance->proposalRevision->status !== 'approved') {
                throw ValidationException::withMessages(['order' => 'Confira o aceite da proposta antes de abrir a OS.']);
            }
            $revision = $order->initialRevision()->where('status', 'draft')->lockForUpdate()->firstOrFail();
            $member = $this->context->membership()->id;
            abort_unless(WorkOrder::query()->whereKey($order->id)->startPlanning($member) === 1, 409);
            $revision->coordinator_membership_id = $member;
            $revision->save();
            $order->refresh();
            $this->audit->current($actor, 'work_order.planning_started', 'work_order', $order->id,
                ['operational_status' => WorkOrderStatus::AwaitingOpening->value],
                $order->only('operational_status', 'planning_started_at', 'planning_started_by_membership_id', 'coordinator_membership_id'),
                ['acceptance_id' => $acceptance->id], $order->customer_id);

            return $order;
        });
    }
}
