<?php

namespace App\Filament\Support;

use App\Actions\ServiceCases\ItemEquipment;
use App\Enums\ServiceClassification;
use App\Models\AssetType;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\WorkOrder;
use App\Services\PlannedMode;
use App\Services\Proposals\ProposalTotals;
use App\Services\ServiceCases\CaseAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final class CaseItemRows
{
    /** Use the same saved rows for the table and its totals. Never present a partial sum as the total. */
    public static function totals(array $lines, CustomerRequest|Proposal|WorkOrder $source, ?ServiceCase $case = null): array
    {
        $label = match (true) {
            $source instanceof WorkOrder || Gate::denies('view', $source) => null,
            $source instanceof CustomerRequest => Gate::allows('create', Proposal::class) ? 'Total estimado' : null,
            $case?->commercial_changes || $source->draftRevision => 'Total em elaboração',
            default => 'Total da proposta',
        };
        $requestItems = $label !== null && $source instanceof CustomerRequest ? $source->items->keyBy('id') : null;
        $quantity = $lines ? '0' : null;
        $rows = $amounts = [];

        foreach ($lines as $key => $line) {
            $units = str_replace(',', '.', (string) ($line['quantity'] ?? ''));
            if ($quantity !== null) {
                $quantity = preg_match(ProposalTotals::QUANTITY_PATTERN, $units) && bccomp($units, '0', 3) > 0
                    ? bcadd($quantity, $units, 3) : null;
            }

            if ($label === null) {
                $rows[$key] = ['price' => null, 'total' => null, 'suggested' => false];

                continue;
            }

            $item = $requestItems?->get($line['id'] ?? null);
            $price = $requestItems !== null ? ($item?->negotiated_price ?? $item?->suggested_price) : ($line['unit_price'] ?? null);
            $price = str_replace(',', '.', (string) $price);
            $price = preg_match(ProposalTotals::MONEY_PATTERN, $price) ? $price : null;
            $amount = ProposalTotals::previewLine(['quantity' => $units, 'unit_price' => $price, 'discount' => $line['discount'] ?? null]);
            if ($amount !== null) {
                $amounts[] = $amount;
            }
            $rows[$key] = [
                'price' => $price,
                'total' => $amount['line_total'] ?? null,
                'suggested' => $item && $item->negotiated_price === null && $price !== null,
            ];
        }

        $quantity = $quantity === null ? null : str_replace('.', ',', rtrim(rtrim($quantity, '0'), '.'));
        $money = $amounts && count($amounts) === count($lines) ? ProposalTotals::sum($amounts) : null;
        if ($money && bccomp($money['subtotal'], ProposalTotals::MAX_MONEY, 2) > 0) {
            $money = null;
        }

        return compact('quantity', 'money', 'label', 'rows');
    }

    /** Keys refer to the document in the table, even when the OS owns later assignments. */
    public static function equipmentCounters(?ServiceCase $case, CustomerRequest|Proposal|WorkOrder $source): array
    {
        if (! $case || Gate::denies('view', $source) || ($source instanceof CustomerRequest && $case->proposal_id)) {
            return [];
        }

        $document = match (true) {
            $source instanceof CustomerRequest => $source,
            $source instanceof Proposal => $source->draftRevision ?? $source->currentRevision,
            default => $source->releasedRevision ?? $source->initialRevision,
        };
        if (! $document) {
            return [];
        }

        $order = $case->relationLoaded('workOrder') ? $case->workOrder : null;
        if ($case->work_order_id && (! $order || Gate::denies('view', $order))) {
            return [];
        }
        $plan = $order?->releasedRevision ?? $order?->initialRevision;
        $lines = ($plan ?? $document)->items->loadMissing('equipmentLinks');
        $owner = $order ?? $source;
        $mayLink = CaseAccess::mayLink($case, $owner);
        $mayRemove = $mayLink && Gate::allows('update', $owner);
        $counters = [];
        foreach ($lines as $line) {
            $key = $plan && $source instanceof Proposal ? $line->source_proposal_item_id : $line->id;
            if (! $key || ! $line->service_id || (! $line->asset_id && ! ItemEquipment::allowsEquipment($line))) {
                continue;
            }
            $count = $line->asset_id ? 1 : $line->equipmentLinks->count();
            $editable = $mayLink && ! $line->asset_id && ($count < (int) $line->quantity || $mayRemove);
            $counters[$key] = [
                'label' => $count.'/'.(int) $line->quantity,
                'complete' => $count === (int) $line->quantity,
                'linked' => $count > 0,
                'line' => $line->id,
                'document' => ($plan ?? $document)->getTable(),
                'action' => $editable ? 'linkEquipment' : ($count ? 'viewEquipment' : null),
                'title' => $editable ? ($count ? 'Gerenciar vínculos' : 'Vincular equipamentos') : 'Ver equipamentos',
            ];
        }

        return $counters;
    }

    /** Resolve the whole table in batches. Never look up an asset outside this customer. */
    public static function summaries(Customer $customer, array $lines, ?string $defaultMode, ?array $locationDefaults = null, string $notesLabel = 'Observações'): array
    {
        $ids = collect($lines)->flatMap(fn ($line) => $line['asset_ids'] ?? [$line['asset_id'] ?? null])->filter()->unique();
        $assets = $customer->assets()->whereKey($ids->all())->get(['id', 'internal_code', 'name', 'tag', 'serial_number', 'asset_type_id'])->keyBy('id');
        $types = AssetType::whereKey(array_filter([...array_column($lines, 'asset_type_id'), ...$assets->pluck('asset_type_id')]))->pluck('name', 'id');
        $services = Service::whereKey(array_filter(array_column($lines, 'service_id')))->get(['id', 'name', 'execution_modes', 'billing_unit', 'requires_asset'])->keyBy('id');
        $sites = null;
        if ($locationDefaults !== null) {
            $siteIds = array_filter([...array_column($lines, 'customer_location_id'), $locationDefaults['default_location_id'] ?? $locationDefaults['customer_location_id'] ?? null]);
            $sites = $customer->locations()->whereKey($siteIds)->pluck('name', 'id');
        }
        $summaries = [];
        foreach ($lines as $key => $line) {
            $asset = $assets->get($line['asset_id'] ?? (count($line['asset_ids'] ?? []) === 1 ? $line['asset_ids'][0] : null));
            $snapshot = $line['service_snapshot'] ?? $line['planning_snapshot'] ?? [];
            $equipment = $line['asset_snapshot'] ?? $snapshot['asset'] ?? $asset?->only(['name', 'tag', 'internal_code', 'serial_number']) ?? [];
            $tag = $equipment['tag'] ?? null;
            $service = $services->get($line['service_id'] ?? null);
            $type = $snapshot['type']['name'] ?? $types->get($line['asset_type_id'] ?? $asset?->asset_type_id);
            $name = $snapshot['service']['name'] ?? $service?->name;
            $identity = array_filter([$tag ?? $equipment['internal_code'] ?? $equipment['serial_number'] ?? null, $equipment['name'] ?? null, $type], filled(...));
            $summary = self::join([...$identity, ! $identity ? ($line['equipment_label'] ?? null) : null, $name ?: ($line['description'] ?? null)]);
            $mode = $line['planned_mode'] ?? PlannedMode::resolve($service?->execution_modes, $defaultMode, null);
            $site = $sites === null ? null : self::siteName($line['planning_snapshot'] ?? $line, $locationDefaults, $sites);
            $classification = ServiceClassification::tryFrom($line['classification_hint'] ?? '')?->getLabel()
                ?? ($service && array_key_exists('classification_hint', $line) ? 'A confirmar' : null);
            $quantity = $line['quantity'] ?? null;
            $summaries[$key] = [
                'label' => $summary ?: 'Item a definir',
                'requiresAsset' => $type || ($snapshot['service']['requires_asset'] ?? $service?->requires_asset),
                'modeLabel' => self::modeLabel($mode),
                'siteLabel' => $mode === 'field' ? ($site ?: 'Local a definir') : null,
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
                'Modalidade' => self::modeLabel($plan['mode']),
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
            'laboratory' => PlannedMode::OPTIONS[$mode],
            'field' => PlannedMode::OPTIONS[$mode].' · '.($site ?: 'Local a definir'),
            default => 'A definir',
        };
    }

    private static function modeLabel(?string $mode): string
    {
        return PlannedMode::OPTIONS[$mode] ?? 'A definir';
    }

    private static function join(array $values): string
    {
        return implode(' · ', array_unique(array_filter($values, filled(...))));
    }
}
