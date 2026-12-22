<?php

namespace App\Filament\Resources\WorkOrderResource;

use App\Actions\WorkOrders\ManageWorkOrderRevisions;
use App\Actions\WorkOrders\SaveDirectWorkOrder;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevision;
use Filament\Facades\Filament;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class DraftForm
{
    // One multi-select represents several independent lines. Keep the form
    // row for each line so validation still points to the right repeater.
    public static function save(array $data, ?WorkOrder $order = null, ?string $fingerprint = null): WorkOrder
    {
        return self::persist($data, $order?->initialRevision->items->keyBy('id'), fn ($normalized) => app(SaveDirectWorkOrder::class)->execute(Filament::auth()->user(), $normalized, $order, $fingerprint));
    }

    public static function saveRevision(array $data, WorkOrder $order, WorkOrderRevision $revision, string $fingerprint): WorkOrderRevision
    {
        return self::persist($data, $revision->items->keyBy('id'), fn ($normalized) => app(ManageWorkOrderRevisions::class)->save(Filament::auth()->user(), $order, $revision->id, $fingerprint, $normalized, $normalized['difference_ids'] ?? []));
    }

    public static function display(array $data, ?WorkOrderRevision $revision = null): array
    {
        $data['default_mode'] = $revision?->default_mode;
        $overrides = $revision?->items->pluck('mode_override', 'id');
        foreach ($data['items'] as &$item) {
            $item['mode_override'] = $overrides?->get($item['id'] ?? null);
            $item['kind'] = $item['asset_id'] ? 'asset' : ($item['asset_type_id'] ? 'type' : 'none');
            $item['asset_ids'] = $item['asset_id'] ? [$item['asset_id']] : [];
            unset($item['asset_id']);
            $item['quantity'] = rtrim(rtrim($item['quantity'], '0'), '.');
        }

        return $data;
    }

    private static function persist(array $data, ?Collection $existing, callable $save): WorkOrder|WorkOrderRevision
    {
        $lines = [];
        $rows = [];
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

            return $save($data);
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
