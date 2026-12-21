<?php

namespace App\Actions\WorkOrders;

use App\Enums\WorkOrderStatus;
use App\Models\OperationalAuthorization;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Numbering\DocumentNumberAllocator;
use App\Services\Tenancy\TenantContext;
use App\Services\WorkOrders\CommercialReleaseGuard;
use App\Services\WorkOrders\ProposalOperationalPlan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class ReleaseWorkOrder
{
    public const METHODS = ['email' => 'E-mail', 'purchase_order' => 'Pedido do cliente', 'written' => 'Autorização escrita'];

    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit, private ResolvePlanning $planning, private DocumentNumberAllocator $allocator, private CommercialReleaseGuard $commercial) {}

    public function execute(User $actor, WorkOrder $record, string $fingerprint, array $authorization): WorkOrder
    {
        return $this->transaction->run(function () use ($actor, $record, $fingerprint, $authorization) {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('release', $order);
            if (in_array($order->operational_status, [WorkOrderStatus::Open, WorkOrderStatus::InProgress], true)) {
                return $order;
            }
            $revision = $order->lockPlanning($fingerprint);
            $acceptance = $this->commercial->initial($order);
            $plan = $this->planning->execute($order->planningData(), true, $revision);
            if ($acceptance) {
                if ($responsibilities = ProposalOperationalPlan::appliedResponsibilities($revision)) {
                    $plan['responsibilities'] = $responsibilities;
                }
                $data = $this->commercial->authorization($acceptance);
            } else {
                $data = Validator::make($authorization, [
                    'authorized_by_name' => 'required|string|max:255', 'occurred_at' => 'required|date_format:Y-m-d H:i:s',
                    'method' => ['required', Rule::in(array_keys(self::METHODS))], 'reference' => 'required|string|max:255',
                ])->validate();
                $occurred = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $data['occurred_at'], $plan['tenant']['timezone']);
                if ($occurred->isFuture() || $occurred->format('Y-m-d H:i:s') !== $data['occurred_at'] || $occurred->utc()->year < 1000) {
                    throw ValidationException::withMessages(['occurred_at' => 'Informe uma data válida de autorização já ocorrida.']);
                }
                $data['occurred_at'] = $occurred->utc();
            }
            $member = $this->context->membership()->id;
            $approval = OperationalAuthorization::query()->create($data + [
                'work_order_id' => $order->id, 'work_order_revision_id' => $revision->id, 'customer_id' => $order->customer_id,
                'kind' => $acceptance ? 'proposal_acceptance' : 'direct_order', 'decision' => 'authorized', 'scope' => $revision->scope, 'recorded_by_membership_id' => $member,
            ]);
            $number = $this->allocator->assignToWorkOrder($actor, $order);
            $now = now('UTC');
            foreach ($revision->items as $i => $item) {
                $plan['items'][$i] += $item->planningData() + $item->only('line_no', 'lineage_key', 'source_proposal_item_id');
                $item->planning_snapshot = $plan['items'][$i];
                $item->classification_hint = $plan['items'][$i]['classification_hint'];
                $item->save();
            }
            $revision->snapshot = $plan + [
                'work_order_id' => $order->id, 'revision_no' => 0, 'origin' => $order->origin, 'source_proposal_revision_id' => $order->source_proposal_revision_id, 'commercial_acceptance_id' => $acceptance?->id, 'number' => $number->display_number,
                'released_at' => $now->toIso8601String(), 'released_by' => $actor->name, 'released_by_membership_id' => $member,
                'authorization' => $approval->attributesToArray(),
            ];
            $revision->status = 'released';
            $revision->released_by_membership_id = $member;
            $revision->released_at = $now;
            $revision->save();
            $order->current_released_revision_id = $revision->id;
            $order->operational_status = WorkOrderStatus::Open;
            $order->opened_at = $now;
            $order->document_number_id = $number->id;
            $order->save();
            $this->audit->current($actor, 'operational_authorization.recorded', 'operational_authorization', $approval->id, after: $approval->attributesToArray(), customerId: $order->customer_id);
            app(GenerateOrderPdf::class)->schedule($actor, $revision);
            $this->audit->current($actor, 'work_order_revision.released', 'work_order_revision', $revision->id, ['status' => 'draft'], ['status' => 'released', 'authorization_id' => $approval->id, 'planning_hash' => $fingerprint], customerId: $order->customer_id);
            $this->audit->current($actor, 'work_order.opened', 'work_order', $order->id, ['operational_status' => 'draft'], $order->only('operational_status', 'current_released_revision_id', 'document_number_id', 'opened_at'), customerId: $order->customer_id);

            return $order;
        });
    }
}
