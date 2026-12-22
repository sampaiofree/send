<?php

namespace App\Services\WorkOrders;

use App\Enums\AssetCustodyEventType;
use App\Enums\ExecutionItemStatus;
use App\Models\DocumentDisposition;
use App\Models\ExecutionDiscrepancy;
use App\Models\ServiceCase;
use App\Models\ServiceExecutionItem;
use App\Models\WorkOrder;
use App\Models\WorkOrderItemDisposition;
use App\Models\WorkOrderRevisionItem;
use App\Services\Executions\PlannedItemProgress;

final readonly class WorkOrderClosureReadiness
{
    public function __construct(private PlannedItemProgress $progress) {}

    public function inspect(WorkOrder $order): array
    {
        $revision = $order->releasedRevision;
        $lines = $revision->items()->with(['executionItems', 'carriedExecutions'])->orderBy('line_no')->get();
        $items = $order->executionItems()->with(['certificates.publishedRevision.finalPdf', 'certificates.workingRevision', 'certificates.number'])->get()->keyBy('id');
        $differences = $order->executionDiscrepancies()->with(['currentResolution.authorization', 'plannedItem', 'affectedItems'])->get()->keyBy('id');
        $destinations = WorkOrderItemDisposition::query()->where('work_order_id', $order->id)->active()->with(['authorization', 'actor.user'])->get();
        $historicLines = WorkOrderRevisionItem::query()->where('work_order_id', $order->id)->whereIn('work_order_revision_id', $order->revisions()->whereIn('status', ['released', 'superseded'])->select('id'))->get()->keyBy('id');
        $documentDestinations = DocumentDisposition::query()->where('work_order_id', $order->id)->active()->with(['authorization', 'actor.user'])->get()->groupBy('execution_item_id');
        $blockers = [];
        if (($acceptance = $order->latestCommercialAcceptance()->first()) && (! $acceptance->latestApplication || in_array($acceptance->latestApplication->revision->status, ['draft', 'abandoned'], true))) {
            $blockers[] = 'O aceite comercial vigente aguarda conclusão da revisão operacional.';
        }
        if (ServiceCase::whereWorkOrderId($order->id)->whereNotNull('planning_changes')->exists()) {
            $blockers[] = 'Há alterações de planejamento pendentes na ficha do atendimento.';
        }
        if ($order->draftRevision()->exists()) {
            $blockers[] = 'Há uma revisão da OS em elaboração.';
        }
        $fulfilledAssets = $lines->flatMap(fn ($line) => $line->coveredExecutions()->filter(fn ($item) => $item->status === ExecutionItemStatus::Performed && $this->progress->matches($line, $item->service_id, $item->asset_id, $item->asset_snapshot['asset_type_id'] ?? null))
            ->map(fn ($item) => $item->asset_id ? $item->asset_id.':'.$item->service_id : 'item:'.$item->id))->unique()->all();
        $substitutions = [];
        $planning = [];
        foreach ($lines as $line) {
            $progress = $this->progress->calculate($line, $line->coveredExecutions());
            // A destination follows an unchanged planning lineage. A changed scope
            // must be evaluated again, while its old decision stays in history.
            $lineageIds = [$line->id];
            $previous = $historicLines->get($line->previous_item_id);
            while ($previous && $this->sameScope($line, $previous)) {
                $lineageIds[] = $previous->id;
                $previous = $historicLines->get($previous->previous_item_id);
            }
            $active = $destinations->whereIn('work_order_revision_item_id', $lineageIds);
            $disposed = '0.000';
            foreach ($active as $event) {
                if ($event->disposition === 'substituted') {
                    $actual = $items->get($event->execution_item_id);
                    $difference = $differences->get($event->discrepancy_id);
                    $key = $actual?->asset_id.':'.$actual?->service_id;
                    if (! $actual || $actual->status !== ExecutionItemStatus::Performed || $difference?->status !== 'resolved'
                        || $difference->blocking_status !== 'non_blocking' || $difference->currentResolution?->authorization?->decision !== 'authorized' || in_array($key, $fulfilledAssets, true) || isset($substitutions[$key])) {
                        $blockers[] = "Item {$line->line_no}: substituição precisa ser reavaliada ou revertida.";

                        continue;
                    }
                    $substitutions[$key] = true;
                }
                $disposed = bcadd($disposed, $event->quantity, 3);
            }
            $remaining = bcsub($progress['outstanding'], $disposed, 3);
            if (bccomp($remaining, '0', 3) > 0) {
                $blockers[] = "Item {$line->line_no}: saldo de {$remaining} sem destinação.";
            } elseif (bccomp($remaining, '0', 3) < 0) {
                $blockers[] = "Item {$line->line_no}: destinação excede o saldo atual. Reverta a destinação correspondente.";
            }
            $planning[$line->id] = ['line' => $line, 'progress' => $progress, 'disposed' => $disposed, 'remaining' => $remaining, 'destinations' => $active];
        }

        foreach ($differences as $difference) {
            if ($difference->status !== 'resolved' || ($difference->currentResolution?->requires_commercial_acceptance && $difference->currentResolution?->authorization?->decision !== 'authorized')) {
                $blockers[] = "Divergência #{$difference->id}: {$difference->label()} aguarda tratamento.";
            }
        }
        $documents = [];
        foreach ($items as $item) {
            if (in_array($item->status, [ExecutionItemStatus::Pending, ExecutionItemStatus::InProgress], true)) {
                $blockers[] = "Execução #{$item->id}: serviço ainda em aberto.";
            }
            if ($item->status !== ExecutionItemStatus::Performed || ! $item->requires_document) {
                continue;
            }
            $published = $item->certificates->contains(fn ($certificate) => $certificate->publishedRevision?->status === 'published' && $certificate->publishedRevision->finalPdf?->status === 'ready');
            $destination = $documentDestinations->get($item->id, collect())->first();
            $blocked = $destination !== null || $differences->contains(fn ($difference) => in_array($difference->blocking_status, ['unassessed', 'blocking'], true)
                && ($difference->execution_item_id === $item->id || $difference->scope === 'whole_order' || $difference->affectedItems->contains('execution_item_id', $item->id)));
            $documents[$item->id] = ['item' => $item, 'published' => $published, 'destination' => $destination, 'blocked' => $blocked];
            if (! $published && ! $destination) {
                $blockers[] = "Execução #{$item->id}: documento obrigatório aguarda publicação ou destinação autorizada.";
            }
        }
        foreach ($order->custodyEvents()->latestPerAssetAndOrder()->get() as $event) {
            if ($event->event_type !== AssetCustodyEventType::Returned) {
                $blockers[] = 'Equipamento '.($event->asset_snapshot['internal_code'] ?? '#'.$event->asset_id).': devolução física pendente.';
            }
        }

        return ['planning' => $planning, 'documents' => $documents, 'blockers' => $blockers, 'used_substitutions' => array_keys($substitutions), 'fulfilled_assets' => $fulfilledAssets];
    }

    private function sameScope(WorkOrderRevisionItem $line, WorkOrderRevisionItem $previous): bool
    {
        $fields = ['lineage_key', 'service_id', 'asset_id', 'asset_type_id', 'planned_mode'];

        return $line->only($fields) === $previous->only($fields) && ($line->planning_snapshot['location']['id'] ?? null) === ($previous->planning_snapshot['location']['id'] ?? null);
    }

    public function publicationBlocked(ServiceExecutionItem $item, ?bool $disposed = null): bool
    {
        return ($disposed ?? DocumentDisposition::query()->where('execution_item_id', $item->id)->active()->exists())
            || ExecutionDiscrepancy::query()->where('work_order_id', $item->work_order_id)->where('customer_id', $item->customer_id)
                ->where(fn ($q) => $q->where('execution_item_id', $item->id)->orWhere('scope', 'whole_order')
                    ->orWhereHas('affectedItems', fn ($affected) => $affected->where('execution_item_id', $item->id)))
                ->whereIn('blocking_status', ['unassessed', 'blocking'])->exists();
    }
}
