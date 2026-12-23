<?php

namespace App\Actions\WorkOrders;

use App\Enums\WorkOrderStatus;
use App\Models\ServiceCase;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class CancelWorkOrder
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit) {}

    public function execute(User $actor, int $caseId, int $version, ?int $revisionId, string $reason): void
    {
        $this->transaction->run(function () use ($actor, $caseId, $version, $revisionId, $reason) {
            $case = ServiceCase::query()->lockForUpdate()->findOrFail($caseId);
            Gate::forUser($actor)->authorize('view', $case);
            $order = $case->workOrder()->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('cancel', $order);
            abort_unless($case->allowsChanges(), 403);
            if ($case->version !== $version || $order->current_released_revision_id !== $revisionId) {
                throw ValidationException::withMessages(['status' => 'A OS mudou. Reabra o atendimento para conferir.']);
            }
            $reason = trim($reason);
            Validator::make(['reason' => $reason], ['reason' => 'required|string|max:2000'])->validate();
            $now = now('UTC');
            $values = ['operational_status' => WorkOrderStatus::Cancelled->value, 'cancelled_at' => $now,
                'cancelled_by_membership_id' => $this->context->membership()->id, 'cancellation_reason' => $reason];
            $updated = WorkOrder::query()->whereKey($order->id)->where('operational_status', $order->operational_status)
                ->toBase()->update($values + ['updated_at' => $now]);
            abort_unless($updated === 1, 409);
            $case->version++;
            $case->save();
            $this->audit->current($actor, 'work_order.cancelled', 'work_order', $order->id,
                ['operational_status' => $order->operational_status->value], $values, customerId: $case->customer_id);
        });
    }
}
