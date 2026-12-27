<?php

namespace App\Models;

use App\Enums\AssetCustodyEventType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One asset per case, with an optional physical movement. */
final class CaseEquipment extends Asset
{
    protected $table = 'assets';

    public function movement(): BelongsTo
    {
        return $this->belongsTo(CustodyHistory::class, 'movement_id');
    }

    public static function forCase(
        ServiceCase $case,
        CustomerRequest|WorkOrder|null $source,
        CustomerRequest|ProposalRevision|WorkOrderRevision|null $document,
        bool $withReceiptStatus = false,
    ): Builder {
        $sourceId = $source instanceof WorkOrder ? $case->work_order_id : $case->customer_request_id;
        $history = $source && $source->id === $sourceId
            ? $source->custodyEvents()->getQuery()
            : CustodyHistory::query()->whereRaw('1 = 0');
        $latest = $history->where('customer_id', $case->customer_id)->selectRaw('MAX(id) AS last_id')->groupBy('asset_id');
        if ($withReceiptStatus) {
            // A new physical entry starts a new receipt cycle, even after a documented return.
            $latest->selectRaw('MAX(CASE WHEN event_type = ? THEN id END) AS entry_id', [AssetCustodyEventType::Received->value]);
        }
        $movements = CustodyHistory::query()
            ->joinSub($latest, 'latest', 'latest.last_id', '=', 'asset_custody_history.id')
            ->select(['asset_id', 'id as movement_id', 'event_type', 'occurred_at']);
        if ($withReceiptStatus) {
            $issued = CustodyReceipt::query()
                ->join('custody_receipt_entries as entries', fn ($join) => $join
                    ->on('entries.tenant_id', '=', 'custody_receipts.tenant_id')
                    ->on('entries.customer_id', '=', 'custody_receipts.customer_id')
                    ->on('entries.custody_receipt_id', '=', 'custody_receipts.id'))
                ->where('custody_receipts.service_case_id', $case->id)
                ->where('custody_receipts.customer_id', $case->customer_id)
                ->whereNotNull('stored_file_id')->whereNotNull('issued_at')
                ->select('entries.asset_custody_event_id');
            $movements->leftJoinSub($issued, 'issued', 'issued.asset_custody_event_id', '=', 'latest.entry_id')
                ->selectRaw("CASE WHEN latest.entry_id IS NULL THEN NULL WHEN issued.asset_custody_event_id IS NULL THEN 'not_issued' ELSE 'issued' END AS receipt_status");
        }

        return self::query()->select(['assets.id', 'assets.status', 'assets.asset_type_id', 'assets.tenant_id', 'assets.customer_id', 'assets.internal_code', 'assets.name', 'assets.tag', 'assets.serial_number', 'last_movement.movement_id'])
            ->when($withReceiptStatus, fn (Builder $query) => $query->addSelect('last_movement.receipt_status'))
            ->leftJoinSub($movements, 'last_movement', 'last_movement.asset_id', '=', 'assets.id')
            ->where('assets.customer_id', $case->customer_id)
            ->where(function (Builder $query) use ($case, $document) {
                $query->whereNotNull('last_movement.movement_id')
                    ->orWhereIn('assets.id', ServiceCaseAsset::query()->active()->select('asset_id')
                        ->where('service_case_id', $case->id)->where('customer_id', $case->customer_id));
                if ($document) {
                    $lines = $document->items()->getQuery()->reorder()->where('customer_id', $case->customer_id);
                    $query->orWhereIn('assets.id', (clone $lines)->whereNotNull('asset_id')->select('asset_id'))
                        ->orWhereIn('assets.id', ServiceItemAsset::query()->select('asset_id')
                            ->where('item_type', $lines->getModel()::class)->where('active', true)
                            ->whereIn('item_id', $lines->whereNull('asset_id')->select('id')));
                }
            })->with(['movement.workOrder.number', 'movement.customerRequest:id,tenant_id,customer_id,status', 'movement.recordedBy.user']);
    }
}
