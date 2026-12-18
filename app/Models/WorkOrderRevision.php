<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkOrderPlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkOrderRevision extends Model
{
    use BelongsToWorkOrderPlan;

    public const FIELDS = ['customer_contact_id', 'default_location_id', 'scope', 'expected_start_date', 'expected_delivery_date', 'purchase_order_reference', 'notes'];

    protected $fillable = [...self::FIELDS, 'customer_id', 'work_order_id', 'created_by_membership_id'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'released_at' => 'immutable_datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(WorkOrderRevisionItem::class)->orderBy('line_no');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(CustomerLocation::class, 'default_location_id');
    }
}
