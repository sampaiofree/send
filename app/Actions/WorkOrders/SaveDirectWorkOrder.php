<?php

namespace App\Actions\WorkOrders;

use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevision;
use App\Models\WorkOrderRevisionItem;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class SaveDirectWorkOrder
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit, private ResolvePlanning $planning) {}

    public function execute(User $actor, array $data, ?WorkOrder $record = null, ?string $fingerprint = null): WorkOrder
    {
        return $this->transaction->run(function () use ($actor, $data, $record, $fingerprint) {
            $gate = Gate::forUser($actor);
            $gate->authorize('create', WorkOrder::class);
            $order = $record ? WorkOrder::query()->lockForUpdate()->findOrFail($record->id) : new WorkOrder;
            $revision = new WorkOrderRevision;
            $before = [];
            if ($record) {
                $gate->authorize('update', $order);
                $revision = $order->lockPlanning($fingerprint);
                $before = $order->planningData();
            }
            $plan = $this->planning->execute($data, false);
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
            $order->fill(Arr::only($plan, ['direct_reason', 'coordinator_membership_id']))->save();
            $revision->work_order_id = $order->id;
            $revision->fill(Arr::only($plan, WorkOrderRevision::FIELDS))->save();
            $existing = $record ? $revision->items->toBase()->keyBy('id') : collect();
            $removed = $existing->except(array_column($plan['items'], 'id'));
            if ($removed->isNotEmpty()) {
                $revision->items()->whereKey($removed->keys()->all())->delete();
            }
            // Move retained draft lines aside before renumbering. Released lines never enter this path.
            $retained = $existing->diffKeys($removed);
            if ($retained->isNotEmpty()) {
                $offset = $existing->count() + count($plan['items']);
                $revision->items()->increment('line_no', $offset);
                foreach ($retained as $item) {
                    $item->line_no += $offset;
                    $item->syncOriginalAttribute('line_no');
                }
            }
            foreach ($plan['items'] as $index => $line) {
                $item = ($line['id'] ?? null) ? ($existing->get($line['id']) ?? throw ValidationException::withMessages(["items.$index.service_id" => 'Item inválido para esta OS.'])) :
                    new WorkOrderRevisionItem(['customer_id' => $customerId, 'work_order_revision_id' => $revision->id, 'lineage_key' => (string) Str::uuid()]);
                $item->fill(Arr::only($line, [...WorkOrderRevisionItem::FIELDS, 'classification_hint']) + ['line_no' => $index + 1])->save();
            }
            $order->refresh()->load('initialRevision.items');
            $this->audit->current($actor, $record ? 'work_order.draft_updated' : 'work_order.draft_created', 'work_order', $order->id, $before, $order->planningData(), ['revision_id' => $revision->id], $customerId);

            return $order;
        });
    }
}
