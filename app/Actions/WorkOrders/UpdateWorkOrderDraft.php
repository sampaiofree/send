<?php

namespace App\Actions\WorkOrders;

use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevision;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\ServiceCases\CaseRegistry;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class UpdateWorkOrderDraft
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit, private ResolvePlanning $planning, private SavePlanningItems $items) {}

    public function execute(User $actor, array $data, WorkOrder $record, string $fingerprint): WorkOrder
    {
        return $this->transaction->run(function () use ($actor, $data, $record, $fingerprint) {
            $gate = Gate::forUser($actor);
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->id);
            $gate->authorize('update', $order);
            $revision = $order->lockPlanning($fingerprint);
            $before = $order->planningData();
            $request = Validator::make($data, ['customer_request' => 'nullable|string|max:10000'])->validate();
            $plan = $this->planning->execute($data, false, $revision);
            $customerId = $plan['customer']['id'];
            if ($customerId !== $order->customer_id) {
                throw ValidationException::withMessages(['customer_id' => 'O cliente da OS é permanente.']);
            }
            $member = $this->context->membership()->id;
            $coordinator = $plan['coordinator_membership_id'];
            $selfAssignment = $coordinator === $member || ($coordinator === null && $order->coordinator_membership_id === $member);
            if ($order->coordinator_membership_id !== $coordinator && ! $selfAssignment) {
                $gate->authorize('assign', WorkOrder::class);
            }
            $order->fill(Arr::only($plan, ['direct_reason', 'coordinator_membership_id']) + $request)->save();
            app(CaseRegistry::class)->register(order: $order);
            $revision->fill(Arr::only($plan, WorkOrderRevision::FIELDS) + Arr::only($data, ['default_mode']) + ['coordinator_membership_id' => $coordinator])->save();
            $this->items->execute($revision, $plan['items'], array_values($data['items'] ?? []));
            $order->refresh()->load('initialRevision.items');
            $this->audit->current($actor, 'work_order.draft_updated', 'work_order', $order->id, $before, $order->planningData(), ['revision_id' => $revision->id], $customerId);

            return $order;
        });
    }
}
