<?php

namespace App\Filament\Support;

use App\Enums\ExecutionItemStatus;
use App\Models\Asset;
use App\Models\ServiceCase;
use App\Models\ServiceExecutionItem;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevisionItem;
use App\Services\Executions\PlannedItemProgress;
use App\Services\Locations\ExecutionLocation;
use App\Services\Tenancy\TenantContext;
use Generator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final class ExecutionBoard
{
    public static function table(ServiceCase $case, WorkOrder $order, string $filter = 'all', string $search = '', int $page = 1, int $perPage = 10, int|string|null $responsible = null): array
    {
        $member = app(TenantContext::class)->membership();
        throw_unless($case->tenant_id === $member->tenant_id && $order->tenant_id === $member->tenant_id
            && $case->work_order_id === $order->id && $case->customer_id === $order->customer_id, AuthorizationException::class);
        Gate::forUser(app(TenantContext::class)->actor())->authorize('view', $order);

        $counts = array_fill_keys(['all', 'mine', 'queue', 'correction', ...array_column(ExecutionItemStatus::cases(), 'value')], 0);
        $filter = isset($counts[$filter]) ? $filter : 'all';
        $responsible = filled($responsible) ? filter_var($responsible, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) : null;
        $search = trim($search);
        $responsibles = [];
        $firstLocation = null;
        $multipleLocations = false;
        $matches = [];
        $total = 0;
        foreach (self::segments($order, $member->id) as [$row, $size]) {
            $item = $row['item'];
            $location = $item?->location_snapshot ?? $row['line']?->planning_snapshot['location'] ?? [];
            $row['location'] = $location['name'] ?? null;
            $firstLocation ??= $location;
            $multipleLocations = $multipleLocations || filled($firstLocation['name'] ?? null) !== filled($row['location'])
                || ExecutionLocation::differs($firstLocation, $location);
            $owner = $item?->queued ? null : $item?->responsible_membership_id;
            if ($owner && $row['responsible']) {
                $responsibles[$owner] = $row['responsible'];
            }
            if ($responsible !== null && $responsible !== ($owner ?? 0)) {
                continue;
            }
            if ($search !== '' && mb_stripos(implode(' ', [
                $row['service'], $row['equipment'], $row['responsible'], $item?->service_snapshot['name'] ?? '',
                $row['line']?->planning_snapshot['service']['name'] ?? '',
            ]), $search) === false) {
                continue;
            }

            $counts['all'] += $size;
            $counts[$row['status']] += $size;
            if ($row['mine']) {
                $counts['mine'] += $size;
            }
            if ($filter === 'all' || $filter === $row['status'] || ($filter === 'mine' && $row['mine'])) {
                $matches[] = [$row, $size];
                $total += $size;
            }
        }

        // A large unassigned quantity is one range. Expand only the units on this page.
        $perPage = max(1, $perPage);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($pages, max(1, $page));
        $offset = ($page - 1) * $perPage;
        $rows = collect();
        foreach ($matches as [$row, $size]) {
            for ($unit = $offset; $unit < $size; $unit++) {
                $rows->push(['key' => $row['key'].'-'.$unit] + $row);
                if ($rows->count() === $perPage) {
                    break 2;
                }
            }
            $offset = max(0, $offset - $size);
        }
        natcasesort($responsibles);

        return compact('rows', 'counts', 'total', 'page', 'pages', 'responsibles', 'multipleLocations');
    }

    /** A segment contains a row and the number of identical planned units it represents. */
    private static function segments(WorkOrder $order, int $member): Generator
    {
        $revision = $order->releasedRevision;
        $lines = $revision->items()->orderBy('id')->with('equipmentLinks')->get()->keyBy('id');
        $progress = app(PlannedItemProgress::class);
        $progress->loadDestinations($lines);

        // Match each historical occurrence to its effective line once, including carried revisions.
        $carried = $revision->executionLinks()->pluck('planned_item_id', 'execution_item_id');
        $items = $order->executionItems()->where('customer_id', $order->customer_id)
            ->with(['responsible.user', 'latestCorrectionRequest'])->orderBy('id')->get();
        $byLine = $items->groupBy(function (ServiceExecutionItem $item) use ($carried, $lines) {
            $id = $carried->get($item->id, $item->planned_item_id);

            return $lines->has($id) ? $id : 0;
        });

        $ids = $lines->flatMap(fn ($line) => $line->equipmentLinks->pluck('asset_id')->push($line->asset_id))
            ->concat($items->pluck('asset_id'))->filter()->unique();
        $assets = Asset::where('customer_id', $order->customer_id)->whereIn('id', $ids)
            ->get(['id', 'internal_code', 'name', 'tag', 'serial_number'])
            ->mapWithKeys(fn ($asset) => [$asset->id => implode(' · ', array_filter($asset->only('internal_code', 'name', 'tag', 'serial_number'), 'filled'))]);

        foreach ($lines as $line) {
            $covered = $byLine->get($line->id, collect());
            $balance = $progress->calculate($line, $covered);
            $available = $balance['available'];
            $physical = $balance['identified'] !== null;
            foreach ($covered as $item) {
                $canCorrect = $item->status === ExecutionItemStatus::Cancelled && ! $item->repeated_from_item_id && bccomp($available, '0', 3) > 0;
                yield [self::occurrence($item, $assets, $member, $line, $canCorrect), 1];
            }
            if (bccomp($available, '0', 3) <= 0) {
                continue;
            }

            // Linked instruments consume available positions before any unidentified units.
            $linked = $line->equipmentLinks->pluck('asset_id')->push($line->asset_id)->filter()->unique()
                ->diff($covered->where('status', '!=', ExecutionItemStatus::Cancelled)->pluck('asset_id'))->sort();
            foreach ($linked->take((int) $available) as $asset) {
                yield [self::planned($line, true, '1.000', $asset, $assets->get($asset)), 1];
                $available = bcsub($available, '1', 3);
            }
            if (bccomp($available, '0', 3) > 0) {
                $whole = bccomp($available, (string) (int) $available, 3) === 0;
                yield [self::planned($line, $physical, $whole ? '1.000' : $available), $whole ? (int) $available : 1];
            }
        }

        foreach ($byLine->get(0, []) as $item) {
            yield [self::occurrence($item, $assets, $member), 1];
        }
    }

    private static function planned(WorkOrderRevisionItem $line, bool $requiresAsset, string $quantity, ?int $asset = null, ?string $equipment = null): array
    {
        return [
            'key' => 'line-'.$line->id.'-'.($asset ?? 'unit'),
            'line' => $line, 'item' => null, 'asset' => $asset, 'requiresAsset' => $requiresAsset,
            'equipment' => $equipment ?? ($requiresAsset ? 'A identificar' : 'Sem equipamento'),
            'service' => $line->description, 'quantity' => $quantity, 'status' => 'pending',
            'responsible' => null, 'mine' => false, 'canCorrect' => false,
        ];
    }

    private static function occurrence(ServiceExecutionItem $item, Collection $assets, int $member, ?WorkOrderRevisionItem $line = null, bool $canCorrect = false): array
    {
        $requiresAsset = $item->service_snapshot['requires_asset'] ?? filled($item->asset_id);
        $status = match (true) {
            filled($item->technicalCorrectionReason()) => 'correction',
            $item->queued => 'queue',
            default => $item->status->value,
        };

        return [
            'key' => 'item-'.$item->id,
            'line' => $line, 'item' => $item, 'asset' => $item->asset_id, 'requiresAsset' => $requiresAsset,
            'equipment' => $assets->get($item->asset_id) ?? ($requiresAsset ? 'Não identificado' : 'Sem equipamento'),
            'service' => $line?->service_id === $item->service_id ? $line->description : ($item->service_snapshot['name'] ?? 'Serviço'),
            'quantity' => $item->quantity, 'status' => $status,
            'responsible' => $item->queued ? null : $item->responsible?->user?->name,
            'mine' => ! $item->queued && $item->responsible_membership_id === $member && (! $item->status->final() || $status === 'correction'),
            'canCorrect' => $canCorrect,
        ];
    }
}
