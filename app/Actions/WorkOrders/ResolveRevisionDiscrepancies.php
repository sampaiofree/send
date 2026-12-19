<?php

namespace App\Actions\WorkOrders;

use App\Enums\ExecutionDiscrepancyKind;
use App\Models\ExecutionDiscrepancy;
use App\Models\User;
use App\Models\WorkOrderRevision;
use App\Services\Audit\ActivityRecorder;
use App\Services\Executions\PlannedItemProgress;
use App\Services\Locations\ExecutionLocation;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final readonly class ResolveRevisionDiscrepancies
{
    public function __construct(private PlannedItemProgress $progress, private ActivityRecorder $audit, private TenantContext $context) {}

    public function execute(User $actor, WorkOrderRevision $revision, Collection $differences): array
    {
        $resolved = [];
        if (! Gate::forUser($actor)->allows('reconcile', $revision->workOrder)) {
            return $resolved;
        }
        $revision->load(['items.executionItems', 'items.carriedExecutions', 'executionLinks']);
        foreach ($differences as $difference) {
            $source = $difference->latestEvent;
            if ($difference->status !== 'in_review' || ! $source?->requires_revision || $source->scope !== 'items'
                || $source->authorization?->decision !== 'authorized' || count($source->affected_items_snapshot) !== 1) {
                continue;
            }
            $actual = $difference->executionItem;
            if (! $actual || ($source->affected_items_snapshot[0]['id'] ?? null) !== $actual->id) {
                continue;
            }
            $addressed = $this->addresses($revision, $difference) && ($difference->kind !== ExecutionDiscrepancyKind::Additional->value || $this->priorAdditional($difference));
            if (! $addressed) {
                continue;
            }
            $event = $difference->events()->create([
                'customer_id' => $difference->customer_id, 'work_order_id' => $difference->work_order_id, 'reference_revision_id' => $difference->reference_revision_id,
                'actor_membership_id' => $this->context->membership()->id, 'authorization_id' => $source->authorization_id,
                'evidence_file_id' => $source->evidence_file_id, 'reconciled_revision_id' => $revision->id,
                'event_type' => 'resolution', 'impact' => $source->impact, 'scope' => $source->scope, 'blocking_status' => 'non_blocking',
                'disposition' => 'revised_order', 'requires_revision' => false, 'requires_commercial_acceptance' => $source->requires_commercial_acceptance,
                'reason' => 'Alteração conferida e autorizada na revisão '.$revision->displayNumber().'. '.$revision->change_reason,
                'affected_items_snapshot' => $source->affected_items_snapshot,
            ]);
            $projection = ['status' => 'resolved', 'blocking_status' => 'non_blocking', 'current_resolution_id' => $event->id];
            ExecutionDiscrepancy::query()->whereKey($difference->id)->projectDiscrepancy($projection);
            $this->audit->current($actor, 'execution_discrepancy.resolution', 'execution_discrepancy', $difference->id, $difference->only('status', 'blocking_status', 'current_resolution_id'), $projection + ['revision_id' => $revision->id, 'authorization_id' => $source->authorization_id], customerId: $difference->customer_id);
            $resolved[] = $difference->id;
        }

        return $resolved;
    }

    public function addresses(WorkOrderRevision $revision, ExecutionDiscrepancy $difference): bool
    {
        $actual = $difference->executionItem;
        if (! $actual || $revision->work_order_id !== $difference->work_order_id) {
            return false;
        }
        $revision->loadMissing(['items.executionItems', 'items.carriedExecutions', 'executionLinks']);
        $items = $revision->items;
        $line = $items->firstWhere('id', $revision->executionLinks->firstWhere('execution_item_id', $actual->id)?->planned_item_id);
        $original = $difference->plannedItem;
        $covered = $line && bccomp($this->progress->calculate($line, $line->coveredExecutions())['excess'], '0', 3) === 0;
        $kind = ExecutionDiscrepancyKind::tryFrom($difference->kind);

        return match ($kind) {
            ExecutionDiscrepancyKind::Additional => $covered,
            ExecutionDiscrepancyKind::Substitution, ExecutionDiscrepancyKind::ServiceChange => $covered && $original && ! $this->progress->matches($original, $actual->service_id, $actual->asset_id, $actual->asset_snapshot['asset_type_id'] ?? null),
            ExecutionDiscrepancyKind::NotFound, ExecutionDiscrepancyKind::NotPerformed => $original?->asset_id && $actual->asset_id === $original->asset_id && ! $items->contains(fn ($item) => $this->progress->matches($item, $original->service_id, $original->asset_id, $original->asset_type_id)),
            ExecutionDiscrepancyKind::QuantityChange => $covered && $original && bccomp($line->quantity, $original->quantity, 3) > 0,
            ExecutionDiscrepancyKind::LocationChange => $covered && ! ExecutionLocation::differs($line->planning_snapshot['location'] ?? null, $actual->location_snapshot) && filled($line->planning_snapshot['location'] ?? null),
            default => false,
        };
    }

    private function priorAdditional(ExecutionDiscrepancy $difference): bool
    {
        $item = $difference->executionItem;
        $date = $difference->latestEvent->authorization->occurred_at;

        return $item->started_at ? $date->lessThan($item->started_at) : (! $item->performed_on || $date->setTimezone($this->context->tenant()->timezone)->toDateString() < $item->performed_on->toDateString());
    }
}
