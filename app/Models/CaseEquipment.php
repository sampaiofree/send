<?php

namespace App\Models;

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

    public static function forCase(ServiceCase $case, CustomerRequest|WorkOrder|null $source, CustomerRequest|ProposalRevision|WorkOrderRevision|null $document): Builder
    {
        $history = $source ? $source->custodyEvents()->getQuery() : CustodyHistory::query()->whereRaw('1 = 0');
        $latest = $history->where('customer_id', $case->customer_id)->selectRaw('MAX(id)')->groupBy('asset_id');
        $movements = CustodyHistory::query()->whereIn('id', $latest)
            ->select(['asset_id', 'id as movement_id', 'event_type', 'occurred_at']);

        return self::query()->select(['assets.id', 'assets.status', 'assets.asset_type_id', 'assets.tenant_id', 'assets.customer_id', 'assets.internal_code', 'assets.name', 'assets.tag', 'assets.serial_number', 'last_movement.movement_id'])
            ->leftJoinSub($movements, 'last_movement', 'last_movement.asset_id', '=', 'assets.id')
            ->where('assets.customer_id', $case->customer_id)
            ->where(function (Builder $query) use ($case, $document) {
                $query->whereNotNull('last_movement.movement_id')
                    ->orWhereIn('assets.id', ServiceCaseAsset::query()->select('asset_id')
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
