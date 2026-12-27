<?php

namespace App\Services\Executions;

use App\Actions\ServiceCases\ItemEquipment;
use App\Enums\ExecutionItemStatus;
use App\Models\ServiceExecutionItem;
use App\Models\WorkOrderItemDisposition;
use App\Models\WorkOrderRevisionItem;
use Illuminate\Support\Collection;

final class PlannedItemProgress
{
    public function loadDestinations(Collection $lines, ?Collection $destinations = null, ?Collection $historicLines = null): void
    {
        if ($lines->isEmpty()) {
            return;
        }
        $orderIds = $lines->pluck('work_order_id')->unique();
        $destinations ??= WorkOrderItemDisposition::whereIn('work_order_id', $orderIds)->active()->get();
        $historicLines ??= $destinations->isEmpty() ? collect() : WorkOrderRevisionItem::whereIn('work_order_id', $orderIds)->get()->keyBy('id');
        foreach ($lines as $line) {
            // A destination follows an unchanged planning lineage. A changed scope
            // must be evaluated again, while its old decision stays in history.
            $lineageIds = [$line->id];
            $previous = $historicLines->get($line->previous_item_id);
            while ($previous && $this->sameScope($line, $previous)) {
                $lineageIds[] = $previous->id;
                $previous = $historicLines->get($previous->previous_item_id);
            }
            $active = $destinations->whereIn('work_order_revision_item_id', $lineageIds);

            $line->setRelation('activeDestinations', $active);
        }
    }

    private function sameScope(WorkOrderRevisionItem $line, WorkOrderRevisionItem $previous): bool
    {
        $fields = ['lineage_key', 'service_id', 'asset_id', 'asset_type_id', 'planned_mode'];

        return $line->only($fields) === $previous->only($fields) && ($line->planning_snapshot['location']['id'] ?? null) === ($previous->planning_snapshot['location']['id'] ?? null);
    }

    public function matches(WorkOrderRevisionItem $line, int $serviceId, ?int $assetId, ?int $typeId): bool
    {
        if ($line->service_id !== $serviceId) {
            return false;
        }
        if ($line->asset_id) {
            return $line->asset_id === $assetId && (! $line->asset_type_id || $line->asset_type_id === $typeId);
        }

        if ($assetId && $line->exists && $line->equipmentLinks->count() >= (int) $line->quantity
            && ! $line->equipmentLinks->contains('asset_id', $assetId)
            && $line->equipmentLinks->contains(fn ($link) => $link->origin !== 'execution')) {
            return false;
        }
        if ($line->asset_type_id) {
            return $line->asset_type_id === $typeId && $assetId !== null;
        }

        // Later links must not erase earlier occurrences recorded without an asset.
        return $assetId !== null
            ? ItemEquipment::allowsEquipment($line)
            : ! ($line->planning_snapshot['service']['requires_asset'] ?? false);
    }

    /**
     * Compare the compatible occurrences against one released planning line.
     * A repeat belongs to the same equipment or original quantity. A completed
     * occurrence stays recorded even if a later attempt fails.
     *
     * @param  Collection<int, ServiceExecutionItem>  $items
     */
    public function calculate(WorkOrderRevisionItem $line, Collection $items, ?ServiceExecutionItem $prospective = null): array
    {
        $items = $items->reject(fn ($item) => $item->status === ExecutionItemStatus::Cancelled);
        $groups = [];
        $originKeys = [];
        $matched = $items->sortBy('id')->values();
        if ($prospective) {
            $matched->push($prospective);
        }

        foreach ($matched as $item) {
            if (! $this->matches($line, $item->service_id, $item->asset_id, $item->asset_snapshot['asset_type_id'] ?? null)) {
                continue;
            }
            $key = $item->asset_id ? 'asset:'.$item->asset_id : ($originKeys[$item->repeated_from_item_id] ?? 'occurrence:'.($item->id ?? 'new'));
            if ($item->id) {
                $originKeys[$item->id] = $key;
            }
            $groups[$key] ??= ['allocated' => '0.000', 'executed' => '0.000', 'identified' => false];
            if ($item->asset_id && $item->status !== ExecutionItemStatus::NotPerformed) {
                $groups[$key]['identified'] = true;
            }
            if (in_array($item->status, [ExecutionItemStatus::Pending, ExecutionItemStatus::InProgress, ExecutionItemStatus::Performed], true)) {
                $groups[$key]['allocated'] = $this->max($groups[$key]['allocated'], $item->quantity);
            }
            if ($item->status === ExecutionItemStatus::InProgress) {
                $groups[$key][$item->queued ? 'queued' : 'in_progress'] = $item->quantity;
            }
            if ($item->status === ExecutionItemStatus::Performed) {
                $groups[$key]['executed'] = $this->max($groups[$key]['executed'], $item->quantity);
            }
        }

        $allocated = '0.000';
        $executed = '0.000';
        $counts = ['queued' => '0.000', 'in_progress' => '0.000'];
        $identified = 0;
        foreach ($groups as $group) {
            $allocated = bcadd($allocated, $group['allocated'], 3);
            $executed = bcadd($executed, $group['executed'], 3);
            if (bccomp($group['executed'], '0', 3) === 0) {
                foreach ($counts as $field => $value) {
                    $counts[$field] = bcadd($value, $group[$field] ?? '0', 3);
                }
            }
            $identified += (int) $group['identified'];
        }

        $disposed = ($line->getRelations()['activeDestinations'] ?? collect())->reduce(fn ($sum, $event) => bcadd($sum, $event->quantity, 3), '0.000');

        return [
            ...$counts,
            'disposed' => $disposed,
            'pending' => $this->max('0.000', bcsub(bcsub($line->quantity, $executed, 3), $disposed, 3)),
            'linked' => $line->asset_id ? 1 : ($line->exists ? $line->equipmentLinks->count() : 0),
            'planned' => $line->quantity,
            'identified' => $line->requiresEquipment() || $identified ? $identified : null,
            'allocated' => $allocated,
            'executed' => $executed,
            'available' => $this->max('0.000', bcsub(bcsub($line->quantity, $allocated, 3), $disposed, 3)),
            'outstanding' => $this->max('0.000', bcsub($line->quantity, $executed, 3)),
            'excess' => $this->max('0.000', bcsub($allocated, $line->quantity, 3)),
            'occurrences' => $items->count(),
            'repetitions' => $items->whereNotNull('repeated_from_item_id')->count(),
            'not_performed' => $items->filter(fn (ServiceExecutionItem $item) => in_array($item->status, [ExecutionItemStatus::NotPerformed, ExecutionItemStatus::Interrupted], true))->count(),
        ];
    }

    private function max(string $first, string $second): string
    {
        return bccomp($first, $second, 3) >= 0 ? $first : $second;
    }
}
