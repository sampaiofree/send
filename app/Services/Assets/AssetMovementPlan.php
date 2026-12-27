<?php

namespace App\Services\Assets;

use App\Models\CustodyHistory;
use App\Models\CustomerRequest;
use App\Models\CustomerRequestItem;
use App\Models\Proposal;
use App\Models\ProposalItem;
use App\Models\ServiceExecutionItem;
use App\Models\WorkOrderItemDisposition;
use App\Models\WorkOrderRevisionItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/** Only identified equipment counts. A service quantity is never a forecast of distinct assets. */
final class AssetMovementPlan
{
    public function expected(): Query
    {
        $lines = $this->orders()->where('work_order_revision_items.planned_mode', 'laboratory')
            ->selectRaw('wo.id AS order_id, NULL AS request_id, NULL AS proposal_id')
            ->toBase()->unionAll($this->requests())->unionAll($this->proposals());

        // A return ends the visit. The old plan cannot make the same asset expected again.
        // If several visits are pending, show one reference, prioritizing an accepted order.
        return DB::query()->fromSub($lines, 'plan')
            ->whereNotExists(CustodyHistory::query()->selectRaw('1')
                ->whereColumn('tenant_id', 'plan.tenant_id')->whereColumn('customer_id', 'plan.customer_id')
                ->whereColumn('asset_id', 'plan.asset_id')
                ->where(fn ($q) => $q->whereColumn('related_order_id', 'plan.order_id')
                    ->orWhereColumn('related_request_id', 'plan.request_id')))
            ->select('plan.*')->selectRaw('ROW_NUMBER() OVER (PARTITION BY tenant_id, customer_id, asset_id
                ORDER BY order_id DESC, proposal_id DESC, request_id DESC) AS priority');
    }

    /** One open assignment is enough, even if another service has been completed. */
    public function unstarted(): Query
    {
        $lines = $this->orders()->whereNotNull('wo.current_released_revision_id')
            ->selectRaw('wo.id AS order_id, work_order_revision_items.service_id');

        return DB::query()->fromSub($lines, 'plan')
            ->whereNotExists(ServiceExecutionItem::query()->selectRaw('1')
                ->whereColumn('tenant_id', 'plan.tenant_id')->whereColumn('customer_id', 'plan.customer_id')
                ->whereColumn('work_order_id', 'plan.order_id')->whereColumn('asset_id', 'plan.asset_id')
                ->whereColumn('service_id', 'plan.service_id')->where('status', '!=', 'cancelled'))
            ->select('tenant_id', 'customer_id', 'asset_id', 'order_id')->distinct();
    }

    private function orders(): Builder
    {
        $disposed = WorkOrderItemDisposition::query()->active()->select('tenant_id', 'customer_id', 'work_order_revision_item_id')
            ->selectRaw('SUM(quantity) AS quantity')->groupBy('tenant_id', 'customer_id', 'work_order_revision_item_id');

        return $this->identified(WorkOrderRevisionItem::query())
            ->join('work_orders AS wo', $this->onParent('work_order_revision_items', 'wo', 'work_order_id'))
            ->join('work_order_revisions AS revision', $this->onParent('work_order_revision_items', 'revision', 'work_order_revision_id'))
            ->whereNotIn('wo.operational_status', ['cancelled', 'completed'])
            ->where(fn ($q) => $q->whereColumn('revision.id', 'wo.current_released_revision_id')
                ->orWhere(fn ($draft) => $draft->whereNull('wo.current_released_revision_id')
                    ->where('wo.origin', 'proposal')->where('revision.revision_no', 0)))
            ->leftJoinSub($disposed, 'disposed', $this->onParent('disposed', 'work_order_revision_items', 'work_order_revision_item_id'))
            ->whereRaw('COALESCE(disposed.quantity, 0) < work_order_revision_items.quantity');
    }

    private function requests(): Builder
    {
        // The service's fixed mode takes precedence over a request override and its default (PlannedMode).
        return $this->identified(CustomerRequestItem::query())
            ->join('customer_requests AS cr', $this->onParent('customer_request_items', 'cr', 'customer_request_id'))
            ->whereIn('cr.id', CustomerRequest::query()->select('id')->awaitingReceipt()->whereDoesntHave('proposals'))
            ->leftJoin('services AS s', fn ($join) => $join->on('s.tenant_id', 'cr.tenant_id')
                ->on('s.id', 'customer_request_items.service_id'))
            ->whereRaw("COALESCE(NULLIF(s.execution_modes, 'both'), customer_request_items.planned_mode, cr.default_mode) = 'laboratory'")
            ->selectRaw('NULL, cr.id, NULL');
    }

    private function proposals(): Builder
    {
        return $this->identified(ProposalItem::query())
            ->join('proposal_revisions AS revision', $this->onParent('proposal_items', 'revision', 'proposal_revision_id'))
            ->join('proposals AS p', $this->onParent('revision', 'p', 'proposal_id'))
            ->whereIn('p.id', Proposal::query()->select('id')->pendingFirstAcceptance())
            ->leftJoin('proposal_revisions AS draft', fn ($join) => $join->on('draft.tenant_id', 'p.tenant_id')
                ->on('draft.customer_id', 'p.customer_id')->on('draft.proposal_id', 'p.id')->where('draft.status', 'draft'))
            ->whereRaw('revision.id = COALESCE(draft.id, p.current_revision_id)')
            ->leftJoin('customer_request_conversions AS origin', $this->onParent('origin', 'p', 'proposal_id'))
            ->where('proposal_items.planned_mode', 'laboratory')
            ->selectRaw('NULL, origin.customer_request_id, p.id');
    }

    private function identified(Builder $items): Builder
    {
        $table = $items->getModel()->getTable();

        return $items->leftJoin('service_item_assets AS link', fn ($join) => $join
            ->on('link.tenant_id', "$table.tenant_id")->on('link.customer_id', "$table.customer_id")
            ->on('link.item_id', "$table.id")->where('link.item_type', $items->getModel()::class)
            ->where('link.active', true)->whereNull("$table.asset_id"))
            ->where(fn ($q) => $q->whereNotNull("$table.asset_id")->orWhereNotNull('link.asset_id'))
            ->select("$table.tenant_id", "$table.customer_id")
            ->selectRaw("COALESCE($table.asset_id, link.asset_id) AS asset_id");
    }

    private function onParent(string $child, string $parent, string $key): \Closure
    {
        return fn (JoinClause $join) => $join->on("$child.tenant_id", "$parent.tenant_id")
            ->on("$child.customer_id", "$parent.customer_id")->on("$child.$key", "$parent.id");
    }
}
