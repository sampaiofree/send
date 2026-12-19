<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkOrderPlan;
use Illuminate\Database\Eloquent\Model;

class OperationalAuthorization extends Model
{
    use BelongsToWorkOrderPlan;

    public const UPDATED_AT = null;

    protected $fillable = ['work_order_id', 'work_order_revision_id', 'customer_id', 'execution_item_id', 'discrepancy_id', 'kind', 'decision', 'authorized_by_name', 'occurred_at', 'method', 'scope', 'reference', 'evidence_file_id', 'recorded_by_membership_id', 'commercial_acceptance_id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime'];
    }
}
