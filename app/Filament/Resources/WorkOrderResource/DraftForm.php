<?php

namespace App\Filament\Resources\WorkOrderResource;

use App\Actions\WorkOrders\SaveDirectWorkOrder;
use App\Models\WorkOrder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class DraftForm
{
    // One multi-select represents several independent lines. Keep the form
    // row for each line so validation still points to the right repeater.
    public static function save(array $data, ?WorkOrder $order = null, ?string $fingerprint = null): WorkOrder
    {
        $lines = [];
        $rows = [];
        $existing = $order?->initialRevision->items->keyBy('id');
        foreach ($data['items'] ?? [] as $index => $item) {
            if ($item['kind'] !== 'asset') {
                $rows[] = $index;
                $lines[] = $item;

                continue;
            }

            $ids = $item['asset_ids'] ?? [];
            if (Validator::make(['ids' => $ids], ['ids' => 'required|array|list', 'ids.*' => 'integer|min:1|distinct'])->fails()) {
                throw ValidationException::withMessages(["items.$index.asset_ids" => 'Selecione um ou mais equipamentos distintos.']);
            }
            $original = $existing?->get($item['id'] ?? null)?->asset_id;
            // Keep the original line on its equipment even if the selection was reordered.
            $retained = array_search($original, $ids) ?: 0;
            foreach ($ids as $key => $id) {
                $rows[] = $index;
                $lines[] = [
                    'asset_id' => $id,
                    'asset_type_id' => null,
                    'quantity' => 1,
                    'id' => $key === $retained ? ($item['id'] ?? null) : null,
                ] + $item;
            }
        }

        try {
            $data['items'] = $lines;

            return app(SaveDirectWorkOrder::class)->execute(Filament::auth()->user(), $data, $order, $fingerprint);
        } catch (ValidationException $failure) {
            $errors = [];
            foreach ($failure->errors() as $field => $messages) {
                if (preg_match('/^items\.(\d+)\.(.+)$/', $field, $parts)) {
                    $row = $rows[$parts[1]];
                    $attribute = $parts[2] === 'asset_id' ? 'asset_ids' : $parts[2];
                    $field = "items.$row.$attribute";
                }
                $errors[$field] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }
    }
}
