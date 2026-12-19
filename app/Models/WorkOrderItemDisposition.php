<?php

namespace App\Models;

use App\Models\Concerns\RecordsFinalDisposition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrderItemDisposition extends Model
{
    use RecordsFinalDisposition;

    protected $fillable = ['customer_id', 'work_order_id', 'work_order_revision_item_id', 'quantity', 'disposition', 'execution_item_id', 'discrepancy_id', 'authorization_id', 'actor_membership_id', 'reason', 'reverses_disposition_id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }

    public function plannedItem(): BelongsTo
    {
        return $this->belongsTo(WorkOrderRevisionItem::class, 'work_order_revision_item_id');
    }
}
