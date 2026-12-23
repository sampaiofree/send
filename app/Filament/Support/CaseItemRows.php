<?php

namespace App\Filament\Support;

use App\Enums\ServiceClassification;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\Service;
use App\Services\PlannedMode;
use Illuminate\Support\Arr;

final class CaseItemRows
{
    /** Resolve the whole table in batches. Never look up an asset outside this customer. */
    public static function summaries(Customer $customer, array $lines, ?string $defaultMode): array
    {
        $ids = collect($lines)->flatMap(fn ($line) => $line['asset_ids'] ?? [$line['asset_id'] ?? null])->filter()->unique();
        $assets = $customer->assets()->whereKey($ids->all())->get(['id', 'internal_code', 'name', 'tag', 'serial_number', 'asset_type_id'])->keyBy('id');
        $types = AssetType::whereKey(array_filter([...array_column($lines, 'asset_type_id'), ...$assets->pluck('asset_type_id')]))->pluck('name', 'id');
        $services = Service::whereKey(array_filter(array_column($lines, 'service_id')))->get(['id', 'name', 'execution_modes', 'billing_unit'])->keyBy('id');
        $summaries = [];
        foreach ($lines as $key => $line) {
            $asset = $assets->get($line['asset_id'] ?? $line['asset_ids'][0] ?? null);
            $snapshot = $line['service_snapshot'] ?? $line['planning_snapshot'] ?? [];
            $equipment = $line['asset_snapshot'] ?? $snapshot['asset'] ?? $asset?->only(['name', 'tag', 'internal_code', 'serial_number']) ?? [];
            $tag = $line['tag'] ?? $equipment['tag'] ?? $equipment['internal_code'] ?? $equipment['serial_number'] ?? null;
            $service = $services->get($line['service_id'] ?? null);
            $type = $snapshot['type']['name'] ?? $types->get($line['asset_type_id'] ?? $asset?->asset_type_id);
            $name = $snapshot['service']['name'] ?? $service?->name;
            $identity = array_filter([$tag, $equipment['name'] ?? null, $type], filled(...));
            $summary = self::join([...$identity, ! $identity ? ($line['equipment_label'] ?? null) : null, $name ?: ($line['description'] ?? null)]);
            $mode = $line['planned_mode'] ?? PlannedMode::resolve($service?->execution_modes, $defaultMode, null);
            $summaries[$key] = [
                'label' => $summary ?: 'Item a definir',
                'details' => self::join([$summary, ...Arr::only($equipment, ['internal_code', 'serial_number']),
                    $name ? ($line['description'] ?? null) : null, $snapshot['service']['billing_unit'] ?? $service?->billing_unit,
                    PlannedMode::OPTIONS[$mode] ?? null,
                    ServiceClassification::tryFrom($line['classification_hint'] ?? '')?->getLabel()
                        ?? ($service && array_key_exists('classification_hint', $line) ? 'A confirmar' : null),
                    $line['technical_instructions'] ?? null, $line['notes'] ?? null]),
            ];
        }

        return $summaries;
    }

    private static function join(array $values): string
    {
        return implode(' · ', array_unique(array_filter($values, filled(...))));
    }
}
