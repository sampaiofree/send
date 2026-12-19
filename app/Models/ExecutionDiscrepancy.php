<?php

namespace App\Models;

use App\Enums\ExecutionDiscrepancyKind;
use App\Models\Builders\ExecutionRecordBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    protected function casts(): array
    {
        return ['detected_at' => 'immutable_datetime', 'expected_quantity' => 'decimal:3', 'actual_quantity' => 'decimal:3'];
    }

    public function label(): string
    {
        return ExecutionDiscrepancyKind::tryFrom($this->kind)?->getLabel() ?? ExecutionDiscrepancyKind::Other->getLabel();
    }

    public function plannedItem(): BelongsTo
    {
        return $this->belongsTo(WorkOrderRevisionItem::class, 'planned_item_id');
    }

    public function executionItem(): BelongsTo
    {
        return $this->belongsTo(ServiceExecutionItem::class);
    }

    public function detectedBy(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'detected_by_membership_id');
    }
}
