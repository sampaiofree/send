<?php

namespace App\Services\ServiceCases;

use App\Enums\AssetCustodyEventType;
use App\Models\CustodyHistory;
use App\Models\CustomerRequest;
use App\Models\CustomerRequestItem;
use App\Models\ProposalItem;
use App\Models\ProposalRevision;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\WorkOrderRevision;
use App\Models\WorkOrderRevisionItem;
use App\Services\PlannedMode;
use Illuminate\Database\Eloquent\Collection as ModelCollection;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class EquipmentMode
{
    public static function allows(?string $existing, ?string $planned, bool $inCustody = false): bool
    {
        if ($inCustody && $planned === 'field') {
            return false;
        }

        return $planned === null || $existing === null || $existing === $planned;
    }

    /** Current physical custody in any case of this tenant. No details of other cases are exposed. */
    public static function inCustody(array $assetIds): array
    {
        if (! $assetIds) {
            return [];
        }

        $open = CustodyHistory::query()->latestPerAssetAndOrder($assetIds)
            ->where('event_type', '!=', AssetCustodyEventType::Returned->value)->pluck('asset_id');

        return array_fill_keys($open->all(), true);
    }

    /** Requests store an override. Commercial and operational revisions store the resolved mode. */
    public static function lineModes(CustomerRequest|ProposalRevision|WorkOrderRevision $document, Collection $lines): array
    {
        if (! $document instanceof CustomerRequest) {
            return $lines->pluck('planned_mode', 'id')->all();
        }

        $modes = self::serviceModes($lines->pluck('service_id')->all());

        return $lines->mapWithKeys(fn ($line) => [
            $line->id => PlannedMode::resolve($modes[$line->service_id] ?? null, $document->default_mode, $line->planned_mode),
        ])->all();
    }

    private static function serviceModes(array $ids): array
    {
        return Service::whereKey(array_unique(array_filter($ids)))->get(['id', 'execution_modes'])
            ->pluck('execution_modes', 'id')->all();
    }

    /** A fixed catalog mode also changes request lines which inherit it, until conversion. */
    public static function assertCatalogChange(Service $service): void
    {
        if (! $service->exists || ! $service->isDirty('execution_modes')) {
            return;
        }
        $cases = ServiceCase::query()->whereNull('closed_at')->whereNull('proposal_id')->whereNull('work_order_id');
        CustomerRequest::query()->whereIn('id', $cases->select('customer_request_id'))
            ->whereHas('items', fn ($items) => $items->where('service_id', $service->id)
                ->where(fn ($linked) => $linked->whereNotNull('asset_id')->orWhereHas('equipmentLinks')))
            ->with(['items' => fn ($items) => $items->select('id', 'customer_request_id', 'asset_id', 'service_id', 'planned_mode')->with('equipmentLinks')])
            ->select('id', 'default_mode')->chunkById(100, function ($requests) use ($service) {
                $catalog = self::serviceModes($requests->flatMap->items->pluck('service_id')->all());
                $external = [];
                foreach ($requests as $request) {
                    $modes = $changed = [];
                    foreach ($request->items as $line) {
                        $mode = $catalog[$line->service_id] ?? null;
                        $before = PlannedMode::resolve($mode, $request->default_mode, $line->planned_mode);
                        $after = $line->service_id === $service->id
                            ? PlannedMode::resolve($service->execution_modes, $request->default_mode, $line->planned_mode) : $before;
                        $ids = self::assetIds($line);
                        self::include($modes, $ids, $after);
                        if ($after !== $before && $after !== null) {
                            self::include($changed, $ids, $after);
                        }
                    }
                    foreach ($changed as $id => $mode) {
                        if ($modes[$id] === 'mixed') {
                            throw ValidationException::withMessages(['execution_modes' => 'A mudança geraria modalidades diferentes para o mesmo equipamento. Revise os vínculos nas solicitações em aberto.']);
                        }
                        if ($mode === 'field') {
                            $external[$id] = $id;
                        }
                    }
                }
                if (self::inCustody(array_values($external))) {
                    throw ValidationException::withMessages(['execution_modes' => 'A mudança tornaria externo um serviço com equipamento em custódia. Revise os vínculos nas solicitações em aberto.']);
                }
            });
    }

    private static function lines(CustomerRequest|ProposalRevision|WorkOrderRevision $document): ModelCollection
    {
        return $document->items()->with('equipmentLinks')->get(['id', 'service_id', 'asset_id', 'planned_mode']);
    }

    public static function forDocument(CustomerRequest|ProposalRevision|WorkOrderRevision|null $document): array
    {
        if (! $document) {
            return [];
        }

        $lines = self::lines($document);

        return self::forLines($lines, self::lineModes($document, $lines));
    }

    /** @return array<int, 'laboratory'|'field'|'mixed'> Defined modes only, keyed by asset. */
    public static function forLines(Collection $lines, array $lineModes): array
    {
        (new ModelCollection($lines))->loadMissing('equipmentLinks');
        $modes = [];
        foreach ($lines as $line) {
            self::include($modes, self::assetIds($line), $lineModes[$line->id] ?? null);
        }

        return $modes;
    }

    private static function assetIds(CustomerRequestItem|ProposalItem|WorkOrderRevisionItem $line): array
    {
        return $line->asset_id ? [$line->asset_id] : $line->equipmentLinks->pluck('asset_id')->all();
    }

    private static function include(array &$modes, array $ids, ?string $planned): void
    {
        if ($planned === null) {
            return;
        }
        foreach ($ids as $id) {
            $modes[$id] = isset($modes[$id]) && $modes[$id] !== $planned ? 'mixed' : $planned;
        }
    }

    /** The caller holds the document and asset locks. Re-read the plan for each independent assignment. */
    public static function assertLink(CustomerRequestItem|ProposalItem|WorkOrderRevisionItem $line, array $ids, string $field): void
    {
        $document = match (true) {
            $line instanceof CustomerRequestItem => CustomerRequest::where('customer_id', $line->customer_id)->findOrFail($line->customer_request_id, ['id', 'default_mode']),
            $line instanceof ProposalItem => ProposalRevision::where('customer_id', $line->customer_id)->findOrFail($line->proposal_revision_id, ['id']),
            default => WorkOrderRevision::where('customer_id', $line->customer_id)->findOrFail($line->work_order_revision_id, ['id']),
        };
        $lines = self::lines($document);
        $perLine = self::lineModes($document, $lines);
        abort_unless(array_key_exists($line->id, $perLine), 403);
        $mode = $perLine[$line->id];
        $existing = self::forLines($lines, $perLine);
        $open = $mode === 'field' ? self::inCustody($ids) : [];
        foreach ($ids as $id) {
            self::check($existing[$id] ?? null, $mode, isset($open[$id]), $field);
        }
    }

    /** Validate the whole proposed plan at once. Unchanged historical conflicts do not block unrelated edits. */
    public static function assertPlan(CustomerRequest|ProposalRevision|WorkOrderRevision $document, array $rows, ?string $defaultMode, array $origins = [], ?CustomerRequest $sourceRequest = null): void
    {
        $saved = $document->exists ? $document->items->loadMissing('equipmentLinks')->keyBy('id') : collect();
        $request = $document instanceof CustomerRequest;
        $services = $request ? self::serviceModes([...array_column($rows, 'service_id'), ...$saved->pluck('service_id')]) : [];
        $sourceModes = $sourceRequest ? self::lineModes($sourceRequest, collect($origins)) : [];
        $defaultChanged = $document->wasChanged('default_mode') || $defaultMode !== $document->default_mode;
        $plan = [];
        foreach ($rows as $index => $row) {
            $line = $saved->get($row['id'] ?? null);
            $planned = $row['planned_mode'] ?? null;
            // A request conversion or first acceptance carries the exact old links into a new document.
            $prior = $line ?? ($saved->isEmpty() ? ($origins[$index] ?? null) : null);
            $previous = $prior instanceof CustomerRequestItem && $sourceRequest ? $sourceModes[$prior->id] : $prior?->planned_mode;
            if ($request) {
                $planned = PlannedMode::resolve($services[$row['service_id']] ?? null, $defaultMode, $planned);
                $previous = PlannedMode::resolve($services[$line?->service_id] ?? null, $document->default_mode, $previous);
            }
            if ($planned === null) {
                continue;
            }
            // Pricing an existing request cannot replace its directly selected asset.
            $direct = array_key_exists('asset_id', $row) ? $row['asset_id'] : $line?->asset_id;
            $ids = $direct ? [(int) $direct] : ($line?->equipmentLinks->pluck('asset_id')->all() ?? []);
            if (isset($origins[$index])) {
                $ids = array_unique([...$ids, ...$origins[$index]->equipmentLinks->pluck('asset_id')]);
            }
            $unchanged = $prior && $previous === $planned && (int) $prior->service_id === (int) ($row['service_id'] ?? null)
                ? self::assetIds($prior) : [];
            $field = $line && $defaultChanged ? 'default_mode' : "items.$index.planned_mode";
            $plan[] = [$planned, $ids, $unchanged, $field];
        }
        self::checkPlan($plan);
    }

    /** The active order may have received equipment or new assignments while the draft was open. */
    public static function assertRevision(WorkOrderRevision $base, WorkOrderRevision $revision): void
    {
        $previous = $base->items->loadMissing('equipmentLinks')->keyBy('id');
        $plan = [];
        foreach ($revision->items->loadMissing('equipmentLinks') as $line) {
            $prior = $previous->get($line->previous_item_id);
            $unchanged = $prior && $prior->service_id === $line->service_id && $prior->planned_mode === $line->planned_mode
                ? self::assetIds($prior) : [];
            $plan[] = [$line->planned_mode, self::assetIds($line), $unchanged, 'revision'];
        }
        self::checkPlan($plan);
    }

    /**
     * Retain the unchanged assignments first, then check additions independently of row order.
     *
     * @param  list<array{?string, array, array, string}>  $plan  Mode, candidate IDs, original IDs in this mode, and error field.
     */
    private static function checkPlan(array $plan): void
    {
        $modes = $changes = $external = [];
        foreach ($plan as [$planned, $ids, $unchanged, $field]) {
            self::include($modes, array_intersect($ids, $unchanged), $planned);
            foreach (array_diff($ids, $unchanged) as $id) {
                $changes[] = [$id, $planned, $field];
                if ($planned === 'field') {
                    $external[$id] = $id;
                }
            }
        }
        $open = self::inCustody(array_values($external));
        foreach ($changes as [$id, $planned, $field]) {
            self::check($modes[$id] ?? null, $planned, isset($open[$id]), $field);
            self::include($modes, [$id], $planned);
        }
    }

    private static function check(?string $existing, ?string $planned, bool $inCustody, string $field): void
    {
        if (! self::allows($existing, $planned, $inCustody)) {
            throw ValidationException::withMessages([$field => $inCustody && $planned === 'field'
                ? 'O equipamento está em custódia. Registre a devolução antes de vinculá-lo a um serviço externo.'
                : 'Use a mesma modalidade em todos os serviços deste equipamento no atendimento.']);
        }
    }
}
