<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkOrderPlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrderRevisionDiscrepancy extends Model
{
    use BelongsToWorkOrderPlan;

    public $timestamps = false;

    protected $fillable = ['customer_id', 'work_order_id', 'work_order_revision_id', 'discrepancy_id'];

    public function discrepancy(): BelongsTo
    {
        return $this->belongsTo(ExecutionDiscrepancy::class);
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(WorkOrderRevision::class, 'work_order_revision_id');
    }
}
