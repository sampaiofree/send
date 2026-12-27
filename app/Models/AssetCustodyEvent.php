<?php

namespace App\Models;

use App\Enums\AssetCustodyEventType;
use App\Models\Builders\ExecutionRecordBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetCustodyEvent extends Model
{
    use BelongsToTenant;

    public bool $linkCapacityExceeded = false;

    public const UPDATED_AT = null;

    protected $fillable = ['customer_request_id', 'work_order_id', 'customer_id', 'asset_id', 'execution_item_id', 'event_type', 'occurred_at', 'recorded_by_membership_id', 'external_person_name', 'condition_notes', 'asset_snapshot', 'evidence_file_id', 'registration_key'];

    protected $hidden = ['registration_key'];

    protected function casts(): array
    {
        return ['event_type' => AssetCustodyEventType::class, 'occurred_at' => 'immutable_datetime', 'asset_snapshot' => 'array'];
    }

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }

    public function newEloquentBuilder($query): ExecutionRecordBuilder
    {
        return new ExecutionRecordBuilder($query);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'recorded_by_membership_id');
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'evidence_file_id');
    }

    public function scopeLatestPerAssetAndOrder(Builder $query, ?array $assetIds = null): Builder
    {
        return $query->whereIn($query->qualifyColumn('id'), CustodyHistory::query()
            ->when($assetIds !== null, fn ($history) => $history->whereIn('asset_id', $assetIds))
            ->selectRaw('MAX(id)')->groupBy('related_request_id', 'related_order_id', 'asset_id'));
    }
}
