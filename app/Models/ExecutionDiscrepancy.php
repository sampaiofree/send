<?php

namespace App\Models;

use App\Models\Builders\ExecutionRecordBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class ExecutionDiscrepancy extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'work_order_id', 'reference_revision_id', 'planned_item_id', 'execution_item_id', 'kind', 'dedupe_key', 'detected_at', 'detected_by_membership_id', 'description', 'expected_quantity', 'actual_quantity'];

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }

    public function newEloquentBuilder($query): ExecutionRecordBuilder
    {
        return new ExecutionRecordBuilder($query);
    }
}
