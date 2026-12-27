<?php

namespace App\Services\Assets;

use App\Models\Asset;
use App\Models\AssetCustodyEvent;
use App\Models\Certificate;
use App\Models\ServiceExecutionItem;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Gate;

final readonly class AssetMovement
{
    public function __construct(private TenantContext $context, private AssetMovementPlan $plan) {}

    /** @return array<string,int> */
    public function counts(User $actor): array
    {
        Gate::forUser($actor)->authorize('viewMovement', Asset::class);

        $query = $this->assets(expected: true);
        foreach ($this->conditions() as $key => [$condition, $bindings]) {
            $query->selectRaw("COUNT(CASE WHEN $condition THEN 1 END) AS `$key`", $bindings);
        }

        return array_map('intval', (array) $query->toBase()->first());
    }

    /** @return Builder<Asset> */
    public function query(User $actor, string $metric = 'inside'): Builder
    {
        Gate::forUser($actor)->authorize('viewMovement', Asset::class);

        $expected = $metric === 'awaiting_receipt';
        $conditions = $this->conditions();
        $query = $this->assets($expected)->whereRaw(...($conditions[$metric] ?? ['1 = 0', []]))
            ->select('assets.*', 'movement.event_type AS movement_type', 'visits.received_at', 'visits.returned_at',
                'ticket.id AS case_id', 'ticket.display_number AS case_number')
            ->withCasts(['received_at' => 'immutable_datetime', 'returned_at' => 'immutable_datetime'])
            ->with(['customer:id,legal_name,trade_name', 'assetType:id,name']);

        if ($expected) {
            return $query->leftJoin('service_cases AS ticket', fn ($join) => $join
                ->on('ticket.tenant_id', 'assets.tenant_id')->on('ticket.customer_id', 'assets.customer_id')
                ->on(fn ($on) => $on->on('ticket.work_order_id', 'expected.order_id')
                    ->orOn('ticket.proposal_id', 'expected.proposal_id')->orOn('ticket.customer_request_id', 'expected.request_id')))
                ->addSelect('expected.order_id', 'expected.request_id')
                ->selectRaw("'Aguardando recebimento' AS movement_reason");
        }

        return $query->leftJoin('service_cases AS ticket', fn ($join) => $join
            ->on('ticket.tenant_id', 'assets.tenant_id')->on('ticket.customer_id', 'assets.customer_id')
            ->on(fn ($on) => $on->on('ticket.work_order_id', 'movement.related_order_id')
                ->orOn('ticket.customer_request_id', 'movement.related_request_id')))
            ->leftJoin('customer_requests AS cr', fn ($join) => $join
                ->on('cr.tenant_id', 'assets.tenant_id')->on('cr.customer_id', 'assets.customer_id')
                ->on('cr.id', 'movement.related_request_id'))
            ->leftJoin('customer_request_conversions AS origin', fn ($join) => $join
                ->on('origin.tenant_id', 'cr.tenant_id')->on('origin.customer_id', 'cr.customer_id')
                ->on('origin.customer_request_id', 'cr.id'))
            ->leftJoin('proposals AS proposal', fn ($join) => $join
                ->on('proposal.tenant_id', 'origin.tenant_id')->on('proposal.customer_id', 'origin.customer_id')
                ->on('proposal.id', 'origin.proposal_id'))
            ->addSelect('movement.related_order_id AS order_id', 'movement.related_request_id AS request_id')
            ->selectRaw("CASE
                WHEN movement.id IS NULL THEN 'Sem movimentação física'
                WHEN movement.event_type = 'returned' THEN 'Entregue ao cliente'
                WHEN movement.event_type = 'released' THEN 'Liberado para devolução'
                WHEN wo.operational_status = 'cancelled' THEN 'OS cancelada · devolução pendente'
                WHEN proposal.cancelled_at IS NOT NULL THEN 'Proposta cancelada · devolução pendente'
                WHEN cr.status = 'cancelled' THEN 'Solicitação cancelada · devolução pendente'
                WHEN ticket.closed_at IS NOT NULL THEN 'Atendimento encerrado · devolução pendente'
                WHEN wo.id IS NULL AND proposal.id IS NOT NULL THEN 'Proposta sem aceite'
                WHEN wo.id IS NULL THEN 'Solicitação sem proposta'
                WHEN wo.operational_status = 'awaiting_opening' THEN 'Aguardando abertura da OS'
                WHEN wo.operational_status = 'draft' THEN 'OS em planejamento'
                WHEN {$conditions['in_progress'][0]} THEN 'Em execução'
                WHEN {$conditions['awaiting_execution'][0]} THEN 'Aguardando execução'
                WHEN {$conditions['awaiting_certification'][0]} THEN 'Aguardando certificação'
                WHEN {$conditions['certified'][0]} THEN 'Certificado publicado'
                WHEN work.performed THEN 'Serviço concluído · sem documento pendente'
                WHEN work.asset_id IS NOT NULL THEN 'Serviço interrompido ou não realizado'
                ELSE 'Recebido sem serviço vinculado'
            END AS movement_reason");
    }

    private function conditions(): array
    {
        $today = CarbonImmutable::today($this->context->tenant()->timezone);
        $period = [$today->utc(), $today->addDay()->utc()];
        $inside = "movement.event_type <> 'returned'";

        $operating = "$inside AND wo.operational_status IN ('open', 'in_progress')";

        return [
            'total' => ['1 = 1', []],
            'inside' => [$inside, []],
            'received_today' => ['visits.received_at >= ? AND visits.received_at < ?', $period],
            'returned_today' => ['visits.returned_at >= ? AND visits.returned_at < ?', $period],
            'awaiting_receipt' => ["expected.asset_id IS NOT NULL AND (movement.id IS NULL OR movement.event_type = 'returned')", []],
            'awaiting_execution' => ["$operating AND (work.pending OR unstarted.asset_id IS NOT NULL) AND COALESCE(work.running, 0) = 0", []],
            'in_progress' => ["$operating AND work.running", []],
            'awaiting_certification' => ["$operating AND work.awaiting_document", []],
            'certified' => ["$inside AND work.published AND NOT work.awaiting_document", []],
            'awaiting_return' => ["movement.event_type = 'released'", []],
            'returned' => ["movement.event_type = 'returned'", []],
        ];
    }

    private function assets(bool $expected): Builder
    {
        // RecordAssetCustody serializes entries across all orders for each asset. The event ID
        // breaks ties when a return and a new entry have the same actual time.
        $visits = AssetCustodyEvent::query()->select('tenant_id', 'customer_id', 'asset_id')
            ->selectRaw("MAX(id) AS last_id,
                MAX(CASE WHEN event_type = 'received' THEN occurred_at END) AS received_at,
                MAX(CASE WHEN event_type = 'returned' THEN occurred_at END) AS returned_at")
            ->groupBy('tenant_id', 'customer_id', 'asset_id');

        return Asset::query()
            ->leftJoinSub($visits, 'visits', fn ($join) => $this->sameAsset($join, 'visits'))
            ->leftJoin('asset_custody_history AS movement', fn ($join) => $this->sameAsset($join, 'movement')
                ->on('movement.id', 'visits.last_id'))
            ->leftJoin('work_orders AS wo', fn ($join) => $join
                ->on('wo.tenant_id', 'assets.tenant_id')->on('wo.customer_id', 'assets.customer_id')
                ->on('wo.id', 'movement.related_order_id'))
            ->leftJoinSub($this->executions(), 'work', fn ($join) => $this->sameAsset($join, 'work')
                ->on('work.work_order_id', 'wo.id'))
            ->leftJoinSub($this->plan->unstarted(), 'unstarted', fn ($join) => $this->sameAsset($join, 'unstarted')
                ->on('unstarted.order_id', 'wo.id'))
            ->when($expected, fn ($query) => $query->leftJoinSub($this->plan->expected(), 'expected',
                fn ($join) => $this->sameAsset($join, 'expected')->where('expected.priority', 1)));
    }

    private function sameAsset(JoinClause $join, string $source): JoinClause
    {
        return $join->on("$source.tenant_id", 'assets.tenant_id')
            ->on("$source.customer_id", 'assets.customer_id')->on("$source.asset_id", 'assets.id');
    }

    private function executions(): Builder
    {
        // Same publication and final disposition rules as WorkOrderClosureReadiness.
        $published = Certificate::query()->select('tenant_id', 'customer_id', 'execution_item_id')
            ->whereNotNull('execution_item_id')->whereHas('publishedRevision', fn ($revision) => $revision
            ->where('status', 'published')->whereHas('finalPdf', fn ($pdf) => $pdf->where('status', 'ready')))
            ->distinct();

        $items = ServiceExecutionItem::query()->whereNotNull('asset_id')->where('status', '!=', 'cancelled')
            ->select('tenant_id', 'customer_id', 'work_order_id', 'asset_id', 'id', 'status', 'requires_document')
            ->withExists('activeDocumentDispositions AS disposed');

        return ServiceExecutionItem::query()->fromSub($items, 'service_execution_items')
            ->leftJoinSub($published, 'pub', fn ($join) => $join->on('pub.tenant_id', 'service_execution_items.tenant_id')
                ->on('pub.customer_id', 'service_execution_items.customer_id')->on('pub.execution_item_id', 'service_execution_items.id'))
            ->select('service_execution_items.tenant_id', 'service_execution_items.customer_id', 'work_order_id', 'asset_id')
            ->selectRaw("MAX(status = 'pending') AS pending, MAX(status = 'in_progress') AS running,
                MAX(status = 'performed') AS performed,
                MAX(status = 'performed' AND requires_document AND pub.execution_item_id IS NULL AND NOT disposed) AS awaiting_document,
                MAX(status = 'performed' AND pub.execution_item_id IS NOT NULL) AS published")
            ->groupBy('service_execution_items.tenant_id', 'service_execution_items.customer_id', 'work_order_id', 'asset_id');
    }
}
