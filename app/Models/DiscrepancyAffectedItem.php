<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiscrepancyAffectedItem extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = ['customer_id', 'work_order_id', 'discrepancy_id', 'execution_item_id'];

    public function executionItem(): BelongsTo
    {
        return $this->belongsTo(ServiceExecutionItem::class);
    }
}
