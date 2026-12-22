<?php

namespace App\Actions\WorkOrders;

use App\Models\ServiceCase;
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

final readonly class SaveDirectWorkOrder
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit, private ResolvePlanning $planning, private SavePlanningItems $items) {}

    public function execute(User $actor, array $data, ?WorkOrder $record = null, ?string $fingerprint = null): WorkOrder
    {
        return $this->transaction->run(function () use ($actor, $data, $record, $fingerprint) {
            $gate = Gate::forUser($actor);
            if (! $record) {
                $gate->authorize('create', WorkOrder::class);
                if (ServiceCase::enabled() && isset($data['registration_key'])) {
                    Validator::make($data, ['registration_key' => 'required|uuid'])->validate();
                    $key = 'order:'.$data['registration_key'];
                    if ($case = ServiceCase::query()->where('origin_key', $key)->lockForUpdate()->first()) {
                        abort_unless($case->owner_id === $this->context->membership()->id && $case->customer_id === (int) ($data['customer_id'] ?? 0), 403);
                        $gate->authorize('view', $case->workOrder);

                        return $case->workOrder;
                    }
                }
            }
            $order = $record ? WorkOrder::query()->lockForUpdate()->findOrFail($record->id) : new WorkOrder;
            $revision = new WorkOrderRevision;
            $before = [];
            if ($record) {
                $gate->authorize('update', $order);
                $revision = $order->lockPlanning($fingerprint);
                $before = $order->planningData();
            }
            $request = Validator::make($data, ['customer_request' => 'nullable|string|max:10000'])->validate();
            $plan = $this->planning->execute($data, false, $revision);
            $customerId = $plan['customer']['id'];
            if ($record && $customerId !== $order->customer_id) {
                throw ValidationException::withMessages(['customer_id' => 'O cliente da OS é permanente.']);
            }
            $member = $this->context->membership()->id;
            $coordinator = $plan['coordinator_membership_id'];
            $selfAssignment = $coordinator === $member || ($coordinator === null && $order->coordinator_membership_id === $member);
            if ($order->coordinator_membership_id !== $coordinator && ! $selfAssignment) {
                $gate->authorize('assign', WorkOrder::class);
            }
            if (! $record) {
                $order->customer_id = $revision->customer_id = $customerId;
                $order->created_by_membership_id = $revision->created_by_membership_id = $member;
            }
            $order->fill(Arr::only($plan, ['direct_reason', 'coordinator_membership_id']) + $request)->save();
            app(CaseRegistry::class)->register(order: $order, key: $key ?? null);
            $revision->work_order_id = $order->id;
            $revision->fill(Arr::only($plan, WorkOrderRevision::FIELDS) + Arr::only($data, ['default_mode']) + ['coordinator_membership_id' => $coordinator])->save();
            $this->items->execute($revision, $plan['items'], array_values($data['items'] ?? []));
            $order->refresh()->load('initialRevision.items');
            $this->audit->current($actor, $record ? 'work_order.draft_updated' : 'work_order.draft_created', 'work_order', $order->id, $before, $order->planningData(), ['revision_id' => $revision->id], $customerId);

            return $order;
        });
    }
}
