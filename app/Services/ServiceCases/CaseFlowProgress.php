<?php

namespace App\Services\ServiceCases;

use App\Enums\AssetCustodyEventType;
use App\Enums\ExecutionItemStatus;
use App\Models\Certificate;
use App\Models\CustomerRequest;
use App\Models\WorkOrder;
use App\Services\WorkOrders\WorkOrderClosureReadiness;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final readonly class CaseFlowProgress
{
    public function __construct(private WorkOrderClosureReadiness $readiness) {}

    public function execution(WorkOrder $order): array
    {
        Gate::authorize('view', $order);
        // Follow the released plan, including work carried over from earlier revisions.
        $inspection = $this->readiness->inspect($order);
        $planned = $executed = $remaining = '0.000';
        foreach ($inspection['planning'] as $line) {
            $progress = $line['progress'];
            $planned = bcadd($planned, $progress['planned'], 3);
            $executed = bcadd($executed, bcsub($progress['planned'], $progress['outstanding'], 3), 3);
            if (bccomp($line['remaining'], '0', 3) > 0) {
                $remaining = bcadd($remaining, $line['remaining'], 3);
            }
        }
        $open = $order->executionItems()->whereIn('status', [ExecutionItemStatus::Pending, ExecutionItemStatus::InProgress])->count();
        $finished = ! $open && bccomp($remaining, '0', 3) === 0;
        $fulfilled = $finished && bccomp($planned, $executed, 3) === 0;
        $ready = ! $inspection['blockers'];
        $certificates = Gate::allows('viewAny', Certificate::class) ? $this->certificates($inspection['documents']) : null;

        return compact('planned', 'executed', 'remaining', 'open', 'finished', 'fulfilled', 'ready', 'certificates');
    }

    private function certificates(array $documents): ?array
    {
        // One obligation per performed service. A correction may coexist with a valid publication.
        $states = [];
        $published = $total = $corrections = 0;
        foreach ($documents as $document) {
            if ($document['destination'] && ! $document['published']) {
                continue;
            }
            $total++;
            $working = $document['item']->certificates->pluck('workingRevision')->filter()->sortByDesc('created_at')->first();
            if ($document['published']) {
                $published++;
                $corrections += (int) ($working && ! in_array($working->status, ['published', 'cancelled', 'superseded'], true));

                continue;
            }
            $label = $working?->status === 'published' ? 'PDF pendente' : ($working?->statusLabel() ?? 'Não iniciado');
            $states[$label] = ($states[$label] ?? 0) + 1;
        }

        return $total ? compact('total', 'published', 'states', 'corrections') : null;
    }

    public function equipment(WorkOrder|CustomerRequest|null $source, Collection $lines): ?array
    {
        if ($source) {
            Gate::authorize($source instanceof WorkOrder ? 'view' : 'recordCustody', $source);
        }
        $lab = $lines->where('planned_mode', 'laboratory');
        $events = $source?->custodyEvents()->with('recordedBy.user', 'asset:id,asset_type_id')->orderBy('id')->get() ?? collect();
        if ($lab->isEmpty() && $events->isEmpty()) {
            return null;
        }

        // Count identified assets once, even when they have multiple services or receipt cycles.
        $latest = $events->toBase()->keyBy('asset_id');
        $received = $latest->count();
        $returned = $latest->where('event_type', AssetCustodyEventType::Returned)->count();
        $released = $latest->where('event_type', AssetCustodyEventType::Released)->count();
        $known = $lab->pluck('asset_id')->filter()->unique();
        $expected = $known->count();
        $missing = $known->diff($latest->keys())->count();
        $unassigned = $latest->except($known->all())->countBy('asset.asset_type_id');
        foreach ($lab->whereNull('asset_id')->whereNotNull('asset_type_id')->groupBy('asset_type_id') as $type => $items) {
            $quantity = (int) $items->sum('quantity');
            $expected += $quantity;
            $missing += max(0, $quantity - $unassigned->get($type, 0));
        }
        $total = $received + $missing;
        $firstReceipt = $events->firstWhere('event_type', AssetCustodyEventType::Received)?->occurred_at;
        $lastReturn = $latest->where('event_type', AssetCustodyEventType::Returned)->max('occurred_at');
        $movements = $events->sortByDesc('occurred_at')->map(fn ($event) => [
            'label' => $event->event_type->getLabel(),
            'asset' => $event->asset_snapshot['tag'] ?? $event->asset_snapshot['internal_code'] ?? '#'.$event->asset_id,
            'at' => $event->occurred_at,
            'actor' => $event->recordedBy?->user?->name,
        ]);

        return compact('received', 'returned', 'released', 'expected', 'total', 'movements', 'firstReceipt', 'lastReturn');
    }
}
