<?php

namespace App\Actions\WorkOrders;

use App\Models\WorkOrderRevision;
use App\Models\WorkOrderRevisionItem;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SavePlanningItems
{
    public function execute(WorkOrderRevision $revision, array $lines, array $formItems = []): void
    {
        $existing = $revision->items()->lockForUpdate()->get()->toBase()->keyBy('id');
        foreach ($lines as $index => $line) {
            if (filled($line['id'] ?? null) && ! $existing->has($line['id'])) {
                throw ValidationException::withMessages(["items.$index.service_id" => 'Item inválido para esta revisão.']);
            }
        }
        $removed = $existing->except(array_column($lines, 'id'));
        if ($removed->isNotEmpty()) {
            $revision->items()->whereKey($removed->keys()->all())->delete();
        }
        $retained = $existing->diffKeys($removed);
        if ($retained->isNotEmpty()) {
            $offset = $existing->count() + count($lines);
            $revision->items()->increment('line_no', $offset);
            foreach ($retained as $item) {
                $item->line_no += $offset;
                $item->syncOriginalAttribute('line_no');
            }
        }
        foreach ($lines as $index => $line) {
            $item = filled($line['id'] ?? null) ? $existing->get($line['id']) : new WorkOrderRevisionItem([
                'customer_id' => $revision->customer_id, 'work_order_id' => $revision->work_order_id,
                'work_order_revision_id' => $revision->id, 'lineage_key' => (string) Str::uuid(),
            ]);
            $item->fill(Arr::only($line, [...WorkOrderRevisionItem::PLANNING_FIELDS, 'classification_hint', 'source_proposal_item_id']) + Arr::only($formItems[$index] ?? [], ['mode_override']) + ['line_no' => $index + 1])->save();
        }
        $revision->load('items');
    }
}
