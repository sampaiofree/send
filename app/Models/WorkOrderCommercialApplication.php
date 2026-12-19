<?php

namespace App\Models;

use App\Models\Builders\ExecutionRecordBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrderCommercialApplication extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['customer_id', 'work_order_id', 'acceptance_id', 'work_order_revision_id', 'actor_membership_id'];

    public function newEloquentBuilder($query): ExecutionRecordBuilder
    {
        return new ExecutionRecordBuilder($query);
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(WorkOrderRevision::class, 'work_order_revision_id');
    }
}
