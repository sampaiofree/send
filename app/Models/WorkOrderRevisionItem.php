<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkOrderPlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class WorkOrderRevisionItem extends Model
{
    use BelongsToWorkOrderPlan;

    public const FIELDS = ['service_id', 'asset_type_id', 'asset_id', 'customer_location_id', 'quantity', 'planned_mode', 'description', 'notes'];

    protected $fillable = [...self::FIELDS, 'customer_id', 'work_order_revision_id', 'line_no', 'classification_hint', 'lineage_key'];

    public function executionItems(): HasMany
    {
        return $this->hasMany(ServiceExecutionItem::class, 'planned_item_id');
    }

    public function latestExecutionItem(): HasOne
    {
        return $this->hasOne(ServiceExecutionItem::class, 'planned_item_id')->latestOfMany();
    }

    protected function casts(): array
    {
        return ['planning_snapshot' => 'array', 'quantity' => 'decimal:3'];
    }
}
