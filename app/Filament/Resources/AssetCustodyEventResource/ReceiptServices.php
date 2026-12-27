<?php

namespace App\Filament\Resources\AssetCustodyEventResource;

use App\Actions\ServiceCases\AddCaseEquipment;
use App\Actions\ServiceCases\ItemEquipment;
use App\Enums\AssetStatus;
use App\Filament\Support\EquipmentServiceLabel;
use App\Models\Asset;
use App\Models\CustomerRequest;
use App\Models\ProposalRevision;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevision;
use App\Models\WorkOrderRevisionItem;
use App\Services\Executions\PlannedItemProgress;
use App\Services\ServiceCases\EquipmentMode;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ReceiptServices
{
    /** @return array{label: string, options: array<string, string>}|array{} */
    public static function forAsset(ServiceCase $case, int $assetId, bool $receiveNow): array
    {
        if ($receiveNow) {
            $source = AddCaseEquipment::receiptSource($case);
            if (! $source) {
                return [];
            }
            $document = ItemEquipment::receiptDocument($source);
        } elseif (AddCaseEquipment::canIdentify($case)) {
            $document = AddCaseEquipment::assignmentDocument($case);
        } else {
            return [];
        }

        return self::forDocument($case->customer_id, [$assetId], $document, $receiveNow)[0][$assetId] ?? [];
    }

    /** @return array<int, array{label: string, options: array<string, string>}> */
    public static function options(CustomerRequest|WorkOrder $source, array $ids): array
    {
        return self::choices($source, $ids)[0];
    }

    /** Resolve the whole batch against one authorized document, including occupied OS slots. */
    private static function choices(CustomerRequest|WorkOrder $source, array $ids): array
    {
        if (! $ids || count($ids) > 100 || Gate::denies('receive', $source)
            || array_any($ids, fn ($id) => ! is_int($id) && ! (is_string($id) && ctype_digit($id)))) {
            return [[], []];
        }

        return self::forDocument($source->customer_id, $ids, ItemEquipment::receiptDocument($source), true);
    }

    private static function forDocument(int $customerId, array $ids, CustomerRequest|ProposalRevision|WorkOrderRevision|null $document, bool $receiveNow): array
    {
        $fields = $available = [];
        $assets = Asset::where('customer_id', $customerId)->whereKey($ids)
            ->get(['id', 'asset_type_id', 'internal_code', 'tag', 'status'])->keyBy('id');
        foreach ($assets as $asset) {
            $fields[$asset->id] = ['label' => $asset->tag ?: $asset->internal_code, 'options' => []];
        }
        if (! $fields || ! $document) {
            return [$fields, $available];
        }

        $conditions = ! ($document instanceof ProposalRevision) || Gate::allows('view', $document->proposal);
        $columns = ['id', 'asset_id', 'asset_type_id', 'service_id', 'quantity', 'planned_mode'];
        if ($conditions) {
            array_push($columns, 'description', 'classification_hint');
            if (! $document instanceof CustomerRequest) {
                $columns[] = 'technical_instructions';
            }
        }
        if ($document instanceof WorkOrderRevision) {
            array_push($columns, 'line_no', 'work_order_id', 'lineage_key', 'previous_item_id', 'planning_snapshot');
        }
        $lines = $document->items()->where('customer_id', $customerId)->with('equipmentLinks')->get($columns);
        $lineModes = EquipmentMode::lineModes($document, $lines);
        $modes = EquipmentMode::forLines($lines, $lineModes);
        $inCustody = $receiveNow ? [] : EquipmentMode::inCustody($assets->modelKeys());
        $assigned = [];
        if ($document instanceof WorkOrderRevision) {
            $optional = $lines->filter(fn ($line) => ! $line->asset_type_id && $line->planning_snapshot
                && ! ($line->planning_snapshot['service']['requires_asset'] ?? false) && ItemEquipment::allowsEquipment($line));
            $optional->load(['executionItems', 'carriedExecutions']);
            app(PlannedItemProgress::class)->loadDestinations($optional);
            foreach ($lines as $line) {
                foreach ($line->asset_id ? [$line->asset_id] : $line->equipmentLinks->pluck('asset_id') as $id) {
                    $assigned[$id][$line->service_id] = true;
                }
            }
        }
        $catalog = Service::with('assetTypeLinks')->where('active', true)->whereKey($lines->pluck('service_id')->filter()->all())
            ->get(['id', 'name', 'compatibility_mode'])->keyBy('id');
        foreach ($lines as $index => $line) {
            $service = $catalog->get($line->service_id);
            $room = ItemEquipment::capacity($line) - $line->equipmentLinks->count();
            if (! $service || $room <= 0) {
                continue;
            }
            $key = class_basename($line).'-'.$line->id;
            $number = $line instanceof WorkOrderRevisionItem ? $line->line_no : $index + 1;
            $available[$key] = ['room' => $room, 'service' => $service->id, 'number' => $number];
            $label = EquipmentServiceLabel::option($number, $service, $line, $room, $conditions);
            $linked = $line->equipmentLinks->keyBy('asset_id');
            foreach ($assets as $asset) {
                $mode = $modes[$asset->id] ?? null;
                if (($receiveNow && $mode === 'field')
                    || ! EquipmentMode::allows($mode, $lineModes[$line->id] ?? null, $receiveNow || isset($inCustody[$asset->id]))) {
                    continue;
                }
                if ($asset->status === AssetStatus::Active && ! isset($assigned[$asset->id][$service->id])
                    && ! $linked->has($asset->id) && (! $line->asset_type_id || $line->asset_type_id === $asset->asset_type_id)
                    && $service->acceptsAssetType($asset->asset_type_id)) {
                    $fields[$asset->id]['options'][$key] = $label;
                }
            }
        }

        return [$fields, $available];
    }

    /** Convert the per-asset choices to the line-based input validated again under lock. */
    public static function links(CustomerRequest|WorkOrder $source, array $ids, mixed $selected): array
    {
        if (! is_array($selected) || count($selected) > 100 || array_diff(array_keys($selected), $ids)) {
            throw ValidationException::withMessages(['asset_ids' => 'Confira os equipamentos selecionados para este recebimento.']);
        }
        $selected = array_filter($selected, fn ($keys) => $keys !== [] && $keys !== null);
        if (! $selected) {
            return [];
        }

        [$fields, $available] = self::choices($source, $ids);
        $links = $errors = [];
        foreach ($selected as $id => $keys) {
            if (! isset($fields[$id])) {
                throw ValidationException::withMessages(['asset_ids' => 'Selecione somente equipamentos do cliente deste atendimento.']);
            }
            $field = "services_by_asset.$id";
            if (! is_array($keys) || ! array_is_list($keys) || count($keys) > 100) {
                $errors[$field] = 'Confira os serviços selecionados.';

                continue;
            }
            $seen = [];
            foreach ($keys as $key) {
                if (! is_string($key) || ! isset($fields[$id]['options'][$key])) {
                    $errors[$field] = 'Escolha um serviço compatível com saldo disponível.';

                    break;
                }
                $unique = $source instanceof WorkOrder ? $available[$key]['service'] : $key;
                if (isset($seen[$unique])) {
                    $errors[$field] = 'Remova o serviço repetido para este equipamento.';

                    break;
                }
                $seen[$unique] = true;
                $links[$key][] = $id;
            }
        }
        foreach ($links as $key => $assets) {
            $line = $available[$key];
            if (count($assets) > $line['room']) {
                foreach ($assets as $id) {
                    $errors["services_by_asset.$id"] ??= "O serviço da linha {$line['number']} tem saldo de {$line['room']}. Reduza os vínculos ou receba sem vincular.";
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $links;
    }
}
