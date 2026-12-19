<?php

namespace App\Services\Executions;

use App\Models\ServiceExecutionItem;
use App\Models\WorkOrderRevision;
use App\Models\WorkOrderRevisionItem;
use Illuminate\Support\Collection;

final readonly class RevisionCoverage
{
    public function __construct(private PlannedItemProgress $progress) {}

    public function lineForRepeat(WorkOrderRevision $revision, ServiceExecutionItem $item): ?WorkOrderRevisionItem
    {
        if ($item->reference_work_order_revision_id === $revision->id) {
            return $item->planned_item_id ? $revision->items()->find($item->planned_item_id) : null;
        }
        $link = $revision->executionLinks()->where('execution_item_id', $item->id)->first();

        return $link ? $revision->items()->find($link->planned_item_id) : null;
    }

    /** Explicit assignments of historical occurrences to a new planning revision. */
    public function inherit(WorkOrderRevision $revision, WorkOrderRevision $base, Collection $differences): void
    {
        $baseItems = $base->items()->with(['executionItems', 'carriedExecutions'])->get()->keyBy('id');
        $newItems = $revision->items;
        $mapped = [];
        foreach ($newItems as $line) {
            $previous = $baseItems->get($line->previous_item_id);
            if ($previous) {
                foreach ($previous->coveredExecutions() as $item) {
                    if ($this->compatible($line, $item)) {
                        $mapped[$item->id] = $line->id;
                    }
                }
            }
        }
        // Additional and changed facts may be related to a newly included line through a linked divergence.
        foreach ($differences as $difference) {
            $item = $difference->executionItem;
            if (! $item || isset($mapped[$item->id])) {
                continue;
            }
            $candidates = $newItems->filter(fn ($line) => $this->compatible($line, $item));
            if ($candidates->count() === 1) {
                $mapped[$item->id] = $candidates->sole()->id;
            }
        }
        // An explicitly identified instrument may be reintroduced after its
        // original line was removed. Only a unique equipment/service match
        // can carry that occurrence; ambiguous lines require conciliation.
        $specificItems = $newItems->whereNotNull('asset_id');
        if ($specificItems->isNotEmpty()) {
            $historical = $revision->workOrder->executionItems()->whereIn('asset_id', $specificItems->pluck('asset_id')->unique())->get();
            foreach ($historical as $item) {
                if (isset($mapped[$item->id])) {
                    continue;
                }
                $candidates = $specificItems->filter(fn ($line) => $this->compatible($line, $item));
                if ($candidates->count() === 1) {
                    $mapped[$item->id] = $candidates->sole()->id;
                }
            }
        }
        foreach ($mapped as $executionId => $lineId) {
            $revision->executionLinks()->create(['customer_id' => $revision->customer_id, 'work_order_id' => $revision->work_order_id, 'planned_item_id' => $lineId, 'execution_item_id' => $executionId]);
        }
    }

    private function compatible(WorkOrderRevisionItem $line, ServiceExecutionItem $item): bool
    {
        return $this->progress->matches($line, $item->service_id, $item->asset_id, $item->asset_snapshot['asset_type_id'] ?? null);
    }
}
