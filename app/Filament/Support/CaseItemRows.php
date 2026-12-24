<?php

namespace App\Filament\Support;

use App\Enums\ServiceClassification;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\Service;
use App\Services\PlannedMode;
use Illuminate\Support\Collection;

final class CaseItemRows
{
    /** Resolve the whole table in batches. Never look up an asset outside this customer. */
    public static function summaries(Customer $customer, array $lines, ?string $defaultMode, ?array $locationDefaults = null, string $notesLabel = 'Observações'): array
    {
        $ids = collect($lines)->flatMap(fn ($line) => $line['asset_ids'] ?? [$line['asset_id'] ?? null])->filter()->unique();
        $assets = $customer->assets()->whereKey($ids->all())->get(['id', 'internal_code', 'name', 'tag', 'serial_number', 'asset_type_id'])->keyBy('id');
        $types = AssetType::whereKey(array_filter([...array_column($lines, 'asset_type_id'), ...$assets->pluck('asset_type_id')]))->pluck('name', 'id');
        $services = Service::whereKey(array_filter(array_column($lines, 'service_id')))->get(['id', 'name', 'execution_modes', 'billing_unit'])->keyBy('id');
        $sites = null;
        if ($locationDefaults !== null) {
            $siteIds = array_filter([...array_column($lines, 'customer_location_id'), $locationDefaults['default_location_id'] ?? $locationDefaults['customer_location_id'] ?? null]);
            $sites = $customer->locations()->whereKey($siteIds)->pluck('name', 'id');
        }
        $summaries = [];
        foreach ($lines as $key => $line) {
            $asset = $assets->get($line['asset_id'] ?? $line['asset_ids'][0] ?? null);
            $snapshot = $line['service_snapshot'] ?? $line['planning_snapshot'] ?? [];
            $equipment = $line['asset_snapshot'] ?? $snapshot['asset'] ?? $asset?->only(['name', 'tag', 'internal_code', 'serial_number']) ?? [];
            $tag = $line['tag'] ?? $equipment['tag'] ?? null;
            $service = $services->get($line['service_id'] ?? null);
            $type = $snapshot['type']['name'] ?? $types->get($line['asset_type_id'] ?? $asset?->asset_type_id);
            $name = $snapshot['service']['name'] ?? $service?->name;
            $identity = array_filter([$tag ?? $equipment['internal_code'] ?? $equipment['serial_number'] ?? null, $equipment['name'] ?? null, $type], filled(...));
            $summary = self::join([...$identity, ! $identity ? ($line['equipment_label'] ?? null) : null, $name ?: ($line['description'] ?? null)]);
            $mode = $line['planned_mode'] ?? PlannedMode::resolve($service?->execution_modes, $defaultMode, null);
            $site = $sites === null ? null : self::siteName($line['planning_snapshot'] ?? $line, $locationDefaults, $sites);
            $classification = ServiceClassification::tryFrom($line['classification_hint'] ?? '')?->getLabel()
                ?? ($service && array_key_exists('classification_hint', $line) ? 'A confirmar' : null);
            $quantity = ($line['kind'] ?? null) === 'asset' && isset($line['asset_ids']) ? count($line['asset_ids']) : ($line['quantity'] ?? null);
            $summaries[$key] = [
                'label' => $summary ?: 'Item a definir',
                'place' => $sites === null ? null : self::placeLabel($mode, $site),
                'detailGroups' => self::detailGroups($line, [
                    'name' => $equipment['name'] ?? $line['equipment_label'] ?? null,
                    'type' => $type,
                    'tag' => $tag,
                    'serial' => $equipment['serial_number'] ?? null,
                    'code' => $equipment['internal_code'] ?? null,
                ], [
                    'name' => $name,
                    'classification' => $classification,
                    'mode' => $mode,
                    'site' => $mode === 'laboratory' ? 'Laboratório próprio' : $site,
                    'quantity' => $quantity,
                ], $notesLabel),
            ];
        }

        return $summaries;
    }

    public static function detailGroups(array $line, array $equipment, array $plan, string $notesLabel = 'Observações'): array
    {
        $quantity = (string) $plan['quantity'];
        $groups = [
            'Equipamento' => [
                'Identificação' => $equipment['name'],
                'Tipo' => $equipment['type'],
                'TAG' => $equipment['tag'],
                'Número de série' => $equipment['serial'],
                'Código interno' => $equipment['code'],
                'Quantidade' => str_replace('.', ',', str_contains($quantity, '.') ? rtrim(rtrim($quantity, '0'), '.') : $quantity),
            ],
            'Serviço' => [
                'Serviço' => $plan['name'],
                'Descrição' => ($line['description'] ?? null) !== $plan['name'] ? ($line['description'] ?? null) : null,
                'Classificação prevista' => $plan['classification'],
                'Modalidade' => PlannedMode::OPTIONS[$plan['mode']] ?? null,
                'Local previsto' => $plan['site'] ?? ($plan['mode'] === 'field' ? 'A definir' : null),
            ],
            'Instruções técnicas' => [
                'Faixa' => $line['measurement_range'] ?? null,
                'Pontos de calibração' => $line['calibration_points'] ?? null,
                'Instruções' => $line['technical_instructions'] ?? null,
                $notesLabel => $line['notes'] ?? null,
            ],
        ];

        return array_filter(array_map(fn (array $fields) => array_filter($fields, filled(...)), $groups));
    }

    public static function siteName(array $line, array $defaults, Collection $sites): ?string
    {
        if (array_key_exists('location', $line)) {
            return $line['location']['name'] ?? null;
        }
        if (($line['location_kind'] ?? null) === 'asset_unlocated') {
            return null;
        }
        $id = $line['customer_location_id'] ?? $defaults['default_location_id'] ?? $defaults['customer_location_id'] ?? null;

        return $line['location_name'] ?? $sites->get($id) ?? $defaults['default_location_name'] ?? null;
    }

    public static function placeLabel(?string $mode, ?string $site): string
    {
        return match ($mode) {
            'laboratory' => 'Laboratório',
            'field' => 'Campo · '.($site ?: 'Local a definir'),
            default => 'A definir',
        };
    }

    private static function join(array $values): string
    {
        return implode(' · ', array_unique(array_filter($values, filled(...))));
    }
}
