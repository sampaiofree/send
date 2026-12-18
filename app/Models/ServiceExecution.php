<?php

namespace App\Models;

use App\Enums\ServiceExecutionMode;
use App\Enums\ServiceExecutionStatus;
use App\Models\Builders\ServiceExecutionBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceExecution extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'work_order_id', 'reference_work_order_revision_id', 'customer_location_id', 'mode', 'location_snapshot', 'responsible_membership_id', 'status', 'started_at', 'ended_at', 'created_by_membership_id', 'notes', 'registration_key'];

    protected $hidden = ['registration_key'];

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }

    protected function casts(): array
    {
        return ['mode' => ServiceExecutionMode::class, 'status' => ServiceExecutionStatus::class, 'location_snapshot' => 'array', 'started_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    public function newEloquentBuilder($query): ServiceExecutionBuilder
    {
        return new ServiceExecutionBuilder($query);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(WorkOrderRevision::class, 'reference_work_order_revision_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ServiceExecutionItem::class);
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'responsible_membership_id');
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'created_by_membership_id');
    }
}
