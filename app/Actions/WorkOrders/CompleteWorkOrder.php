<?php

namespace App\Actions\WorkOrders;

use App\Enums\WorkOrderStatus;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use App\Services\WorkOrders\WorkOrderClosureReadiness;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class CompleteWorkOrder
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit, private WorkOrderClosureReadiness $readiness) {}

    public function execute(User $actor, WorkOrder $record, int $revisionId, string $reason): WorkOrder
    {
        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => 'required|string|max:10000'])->validate();

        return $this->transaction->run(function () use ($actor, $record, $revisionId, $reason) {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('close', $order);
            if ($order->operational_status === WorkOrderStatus::Completed) {
                return $order;
            }
            if ($order->current_released_revision_id !== $revisionId) {
                throw ValidationException::withMessages(['reason' => 'A revisão vigente mudou. Confira o encerramento novamente.']);
            }
            $inspection = $this->readiness->inspect($order);
            if ($inspection['blockers']) {
                throw ValidationException::withMessages(['reason' => implode(' ', $inspection['blockers'])]);
            }
            $before = $order->operational_status->value;
            WorkOrder::query()->whereKey($order->id)->complete($revisionId, $this->context->membership()->id, $reason);
            $order->refresh();
            $this->audit->current($actor, 'work_order.completed', 'work_order', $order->id, ['operational_status' => $before], $order->only('operational_status', 'completed_at', 'completed_by_membership_id', 'closure_reason', 'current_released_revision_id') + [
                'planning' => collect($inspection['planning'])->map(fn ($row) => ['executed' => $row['progress']['executed'], 'disposition_ids' => $row['destinations']->pluck('id')->all()])->all(),
                'documents' => collect($inspection['documents'])->map(fn ($row) => ['published_revision_ids' => $row['item']->certificates->pluck('current_published_revision_id')->filter()->values()->all(), 'disposition_id' => $row['destination']?->id])->all(),
            ], customerId: $order->customer_id);

            return $order;
        });
    }
}
