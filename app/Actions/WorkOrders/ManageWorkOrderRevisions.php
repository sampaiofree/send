<?php

namespace App\Actions\WorkOrders;

use App\Actions\ServiceCases\ItemEquipment;
use App\Enums\PermissionKey;
use App\Models\ServiceCase;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevision;
use App\Models\WorkOrderRevisionItem;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use App\Services\WorkOrders\ProposalOperationalPlan;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class ManageWorkOrderRevisions
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit, private ResolvePlanning $planning, private SavePlanningItems $items) {}

    public function create(User $actor, WorkOrder $record, string $key, string $reason, array $differenceIds = []): WorkOrderRevision
    {
        return $this->transaction->run(function () use ($actor, $record, $key, $reason, $differenceIds) {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('revise', $order);
            Validator::make(['key' => $key, 'reason' => $reason], ['key' => 'required|uuid', 'reason' => 'required|string|max:10000'])->validate();
            if ($existing = WorkOrderRevision::query()->where('registration_key', $key)->first()) {
                abort_unless($existing->work_order_id === $order->id && $existing->created_by_membership_id === $this->context->membership()->id, 403);

                return $existing;
            }
            if (ServiceCase::enabled() && ServiceCase::whereWorkOrderId($order->id)->whereNotNull('planning_changes')->exists()) {
                $this->invalid('reason', 'Prepare a revisão com o planejamento salvo no atendimento antes de aplicar outras alterações.');
            }
            if ($order->draftRevision()->exists()) {
                $this->invalid('reason', 'Já existe uma revisão em elaboração. Continue o rascunho existente.');
            }
            $base = $order->releasedRevision()->where('status', 'released')->lockForUpdate()->firstOrFail();
            $revision = $order->revisions()->create($base->only([...WorkOrderRevision::FIELDS, 'default_mode']) + [
                'customer_id' => $order->customer_id, 'created_by_membership_id' => $this->context->membership()->id,
                'coordinator_membership_id' => $order->coordinator_membership_id, 'base_revision_id' => $base->id,
                'revision_no' => $order->revisions()->max('revision_no') + 1, 'registration_key' => $key, 'change_reason' => $reason,
            ]);
            $revision->refresh();
            $base->items->load('equipmentLinks');
            foreach ($base->items as $line) {
                $copy = $revision->items()->create($line->only([...WorkOrderRevisionItem::PLANNING_FIELDS, 'mode_override', 'classification_hint', 'line_no', 'lineage_key', 'source_proposal_item_id']) + [
                    'customer_id' => $order->customer_id, 'work_order_id' => $order->id, 'previous_item_id' => $line->id,
                ]);
                ItemEquipment::inherit($copy, $line);
            }
            $revision->load('items');
            $this->syncLinks($actor, $order, $revision, $differenceIds);
            $plan = Arr::only($base->snapshot, [...WorkOrderRevision::FIELDS, 'tenant', 'customer', 'contact', 'location', 'coordinator', 'coordinator_membership_id', 'direct_reason', 'items']);
            $revision->preview_snapshot = $this->snapshot($revision, $plan);
            $revision->save();
            $this->audit->current($actor, 'work_order_revision.created', 'work_order_revision', $revision->id, after: ['revision_no' => $revision->revision_no, 'base_revision_id' => $base->id, 'reason' => $reason, 'difference_ids' => $differenceIds], customerId: $order->customer_id);

            return $revision->refresh();
        });
    }

    public function save(User $actor, WorkOrder $record, int $revisionId, string $fingerprint, array $input, array $differenceIds): WorkOrderRevision
    {
        return $this->transaction->run(function () use ($actor, $record, $revisionId, $fingerprint, $input, $differenceIds) {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('revise', $order);
            $revision = $this->lockDraft($order, $revisionId, $fingerprint);
            Validator::make($input, ['change_reason' => 'required|string|max:10000', 'customer_id' => 'required|integer', 'direct_reason' => 'required|string'])->validate();
            if ((int) $input['customer_id'] !== $order->customer_id || $input['direct_reason'] !== $order->direct_reason) {
                $this->invalid('customer_id', 'O cliente e a identidade da OS são permanentes.');
            }
            $before = $revision->planningData() + ['change_reason' => $revision->change_reason, 'difference_ids' => $revision->discrepancyLinks()->pluck('discrepancy_id')->all()];
            $plan = $this->planning->execute($input, false, $revision);
            $coordinator = $plan['coordinator_membership_id'];
            $member = $this->context->membership()->id;
            if ($coordinator !== $revision->coordinator_membership_id) {
                if ($coordinator === $member) {
                    Gate::forUser($actor)->authorize(PermissionKey::WorkOrdersManage->value);
                } elseif ($coordinator !== null || $revision->coordinator_membership_id !== $member) {
                    Gate::forUser($actor)->authorize('assign', WorkOrder::class);
                }
            }
            $revision->fill(Arr::only($plan, WorkOrderRevision::FIELDS) + Arr::only($input, ['default_mode']) + ['coordinator_membership_id' => $coordinator, 'change_reason' => $input['change_reason']])->save();
            $this->items->execute($revision, $plan['items'], array_values($input['items'] ?? []));
            $this->syncLinks($actor, $order, $revision, $differenceIds);
            $revision->preview_snapshot = $this->snapshot($revision, $plan);
            $revision->save();
            $this->audit->current($actor, 'work_order_revision.draft_updated', 'work_order_revision', $revision->id, $before, $revision->planningData() + ['change_reason' => $revision->change_reason, 'difference_ids' => $differenceIds], customerId: $order->customer_id);

            return $revision->refresh();
        });
    }

    public function abandon(User $actor, WorkOrder $record, int $revisionId, string $fingerprint, string $reason): WorkOrderRevision
    {
        return $this->transaction->run(function () use ($actor, $record, $revisionId, $fingerprint, $reason) {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('revise', $order);
            $revision = $order->revisions()->lockForUpdate()->findOrFail($revisionId);
            if ($revision->status === 'abandoned') {
                return $revision;
            }
            $revision = $this->lockDraft($order, $revisionId, $fingerprint);
            Validator::make(['reason' => $reason], ['reason' => 'required|string|max:10000'])->validate();
            $revision->status = 'abandoned';
            $revision->abandon_reason = $reason;
            $revision->abandoned_by_membership_id = $this->context->membership()->id;
            $revision->abandoned_at = now('UTC');
            $revision->save();
            $this->audit->current($actor, 'work_order_revision.abandoned', 'work_order_revision', $revision->id, ['status' => 'draft'], ['status' => 'abandoned', 'reason' => $reason], customerId: $order->customer_id);

            return $revision;
        });
    }

    public function lockDraft(WorkOrder $order, int $revisionId, string $fingerprint): WorkOrderRevision
    {
        $revision = $order->revisions()->lockForUpdate()->findOrFail($revisionId);
        $revision->setRelation('workOrder', $order);
        $revision->setRelation('items', $revision->items()->lockForUpdate()->get());
        if ($revision->revision_no === 0 || $revision->status !== 'draft' || $revision->base_revision_id !== $order->current_released_revision_id || ! hash_equals($revision->fingerprint(), $fingerprint)) {
            $this->invalid('revision', 'A revisão ou suas divergências mudaram. Reabra a conferência antes de continuar.');
        }

        return $revision;
    }

    public function snapshot(WorkOrderRevision $revision, array $plan): array
    {
        $plan += ProposalOperationalPlan::documentFields($revision);
        foreach ($revision->items as $index => $item) {
            $plan['items'][$index] = array_replace($plan['items'][$index], $item->planningData(), $item->only('classification_hint', 'line_no', 'lineage_key', 'previous_item_id', 'source_proposal_item_id'));
        }

        return json_decode(json_encode($plan, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }

    private function syncLinks(User $actor, WorkOrder $order, WorkOrderRevision $revision, array $ids): void
    {
        Validator::make(['difference_ids' => $ids], ['difference_ids' => 'array', 'difference_ids.*' => 'integer|min:1|distinct'])->validate();
        $ids = collect($ids)->map(fn ($id) => (int) $id)->sort()->values();
        $existing = $revision->discrepancyLinks()->pluck('discrepancy_id')->sort()->values();
        if ($existing->all() === $ids->all()) {
            return;
        }
        Gate::forUser($actor)->authorize('reconcile', $order);
        $added = $ids->diff($existing);
        $differences = $order->executionDiscrepancies()->whereKey($added->all())->with('latestEvent')->get();
        if ($differences->count() !== $added->count() || $differences->contains(fn ($d) => $d->status !== 'in_review' || ! $d->latestEvent?->requires_revision)) {
            $this->invalid('difference_ids', 'Selecione divergências desta OS encaminhadas para revisão.');
        }
        $revision->discrepancyLinks()->whereIn('discrepancy_id', $existing->diff($ids)->all())->delete();
        foreach ($added as $id) {
            $revision->discrepancyLinks()->create(['customer_id' => $order->customer_id, 'work_order_id' => $order->id, 'discrepancy_id' => $id]);
        }
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
