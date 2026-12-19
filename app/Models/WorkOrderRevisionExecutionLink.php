<?php

namespace App\Models;

use App\Models\Builders\ExecutionRecordBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class WorkOrderRevisionExecutionLink extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = ['customer_id', 'work_order_id', 'work_order_revision_id', 'planned_item_id', 'execution_item_id'];

    public function newEloquentBuilder($query): ExecutionRecordBuilder
    {
        return new ExecutionRecordBuilder($query);
    }
}
