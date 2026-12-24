<?php

namespace App\Models\Builders;

use App\Enums\WorkOrderStatus;
use App\Models\OperationalAuthorization;
use App\Models\ProposalRevision;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevision;
use App\Models\WorkOrderRevisionDiscrepancy;
use App\Models\WorkOrderRevisionItem;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;

final class WorkOrderBuilder extends TenantBuilder
{
    protected function assertMutableColumns(array $columns): void
    {
        parent::assertMutableColumns($columns);
        $columns = array_map(fn ($column) => Str::afterLast($column, '.'), $columns);
        throw_if(array_intersect($columns, ['id', 'customer_id', 'work_order_id', 'work_order_revision_id', 'lineage_key', 'created_by_membership_id', 'revision_no', 'base_revision_id', 'registration_key', 'previous_item_id', 'discrepancy_id', 'source_proposal_id', 'source_proposal_revision_id', 'origin', 'planning_started_at', 'planning_started_by_membership_id', 'cancelled_at', 'cancelled_by_membership_id', 'cancellation_reason']), AuthorizationException::class);
        // Group existing OR conditions before applying the draft-only predicate.
        $this->callScope(fn () => match ($this->model::class) {
            WorkOrder::class => $this->where('operational_status', WorkOrderStatus::Planning),
            WorkOrderRevision::class => $this->where('status', 'draft'),
            WorkOrderRevisionItem::class, WorkOrderRevisionDiscrepancy::class => $this->whereIn('work_order_revision_id', WorkOrderRevision::query()->select('id')->where('status', 'draft')),
            OperationalAuthorization::class => throw new AuthorizationException,
        });
    }

    public function adoptProposal(ProposalRevision $revision): int
    {
        throw_unless($this->model instanceof WorkOrder && $this->hasApproval($revision->id, $revision->proposal_id, $revision->customer_id), AuthorizationException::class);

        return $this->where('customer_id', $revision->customer_id)->where('operational_status', WorkOrderStatus::Planning)->where('source_proposal_id', $revision->proposal_id)->whereNull('source_proposal_revision_id')
            ->toBase()->update(['origin' => 'proposal', 'source_proposal_revision_id' => $revision->id, 'updated_at' => now('UTC')]);
    }

    public function startPlanning(int $memberId): int
    {
        throw_unless($this->model instanceof WorkOrder, AuthorizationException::class);
        $now = now('UTC')->format('Y-m-d H:i:s.u');

        return $this->where('operational_status', WorkOrderStatus::AwaitingOpening)->whereNull('planning_started_at')
            ->toBase()->update(['operational_status' => WorkOrderStatus::Planning->value, 'coordinator_membership_id' => $memberId,
                'planning_started_by_membership_id' => $memberId, 'planning_started_at' => $now, 'updated_at' => $now]);
    }

    public function markInProgress(): int
    {
        throw_unless($this->model instanceof WorkOrder, AuthorizationException::class);

        return $this->where('operational_status', 'open')
            ->where(fn ($query) => $query->whereHas('executions', fn ($q) => $q->whereNotNull('started_at'))
                ->orWhereHas('executionItems', fn ($q) => $q->whereIn('status', ['in_progress', 'performed', 'not_performed', 'interrupted'])))
            ->toBase()->update(['operational_status' => 'in_progress', 'updated_at' => now('UTC')]);
    }

    public function complete(int $revisionId, int $memberId, string $reason): int
    {
        throw_unless($this->model instanceof WorkOrder, AuthorizationException::class);

        return $this->where('current_released_revision_id', $revisionId)->whereIn('operational_status', ['open', 'in_progress'])
            ->toBase()->update(['operational_status' => 'completed', 'completed_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'completed_by_membership_id' => $memberId, 'closure_reason' => $reason, 'updated_at' => now('UTC')]);
    }

    public function supersedeRevision(): int
    {
        throw_unless($this->model instanceof WorkOrderRevision, AuthorizationException::class);

        return $this->where('status', 'released')->toBase()->update(['status' => 'superseded', 'updated_at' => now('UTC')]);
    }

    public function adoptRevision(WorkOrderRevision $revision, int $previousId): int
    {
        throw_unless($this->model instanceof WorkOrder && $revision->status === 'released' && $revision->base_revision_id === $previousId, AuthorizationException::class);

        return $this->whereKey($revision->work_order_id)->where('customer_id', $revision->customer_id)->where('current_released_revision_id', $previousId)->whereIn('operational_status', ['open', 'in_progress'])
            ->toBase()->update(['current_released_revision_id' => $revision->id, 'coordinator_membership_id' => $revision->coordinator_membership_id, 'updated_at' => now('UTC')]);
    }

    public function delete()
    {
        throw_unless($this->model instanceof WorkOrderRevisionItem || $this->model instanceof WorkOrderRevisionDiscrepancy, AuthorizationException::class);
        $this->assertMutableColumns([]);

        return parent::delete();
    }

    public function forceDelete()
    {
        throw new AuthorizationException;
    }

    public function insert(array $values): bool
    {
        throw new AuthorizationException;
    }

    private function hasApproval(?int $revisionId, ?int $proposalId, int $customerId): bool
    {
        return ProposalRevision::query()->whereKey($revisionId)
            ->where('customer_id', $customerId)->where('proposal_id', $proposalId)->where('status', 'approved')
            ->whereHas('decision', fn ($query) => $query->where('decision', 'approved'))->exists();
    }

    public function insertGetId(array $values, $sequence = null)
    {
        if ($this->model instanceof WorkOrder) {
            throw_unless(($values['operational_status'] ?? null) === WorkOrderStatus::AwaitingOpening->value && ($values['origin'] ?? null) === 'proposal' && $this->hasApproval(
                $values['source_proposal_revision_id'] ?? null, $values['source_proposal_id'] ?? null, $values['customer_id']
            ), AuthorizationException::class);
        }
        if ($this->model instanceof WorkOrderRevisionItem || $this->model instanceof WorkOrderRevisionDiscrepancy || $this->model instanceof OperationalAuthorization) {
            $statuses = $this->model instanceof OperationalAuthorization && in_array($values['kind'] ?? null, ['scope_change', 'final_disposition'], true) ? ['released', 'superseded'] : ['draft'];
            throw_unless(WorkOrderRevision::query()->whereIn('status', $statuses)->lockForUpdate()->find($values['work_order_revision_id'] ?? null), AuthorizationException::class);
        }

        return parent::insertGetId($values, $sequence);
    }
}
