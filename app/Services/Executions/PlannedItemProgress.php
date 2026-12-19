<?php

namespace App\Services\Executions;

use App\Enums\ExecutionItemStatus;
use App\Models\ServiceExecutionItem;
use App\Models\WorkOrderRevisionItem;
use Illuminate\Support\Collection;

final class PlannedItemProgress
{
    public function matches(WorkOrderRevisionItem $line, int $serviceId, ?int $assetId, ?int $typeId): bool
    {
        if ($line->service_id !== $serviceId) {
            return false;
        }
        if ($line->asset_id) {
            return $line->asset_id === $assetId && (! $line->asset_type_id || $line->asset_type_id === $typeId);
        }

        return $line->asset_type_id ? $line->asset_type_id === $typeId && $assetId !== null : $assetId === null;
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
            if ($item->status === ExecutionItemStatus::Performed) {
                $groups[$key]['executed'] = $this->max($groups[$key]['executed'], $item->quantity);
            }
        }

        $allocated = '0.000';
        $executed = '0.000';
        $identified = 0;
        foreach ($groups as $group) {
            $allocated = bcadd($allocated, $group['allocated'], 3);
            $executed = bcadd($executed, $group['executed'], 3);
            $identified += (int) $group['identified'];
        }

        return [
            'planned' => $line->quantity,
            'identified' => $line->asset_id || $line->asset_type_id ? $identified : null,
            'allocated' => $allocated,
            'executed' => $executed,
            'available' => $this->max('0.000', bcsub($line->quantity, $allocated, 3)),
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
