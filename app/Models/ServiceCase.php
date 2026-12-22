<?php

namespace App\Models;

use App\Enums\ServiceCaseStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceCase extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'owner_id', 'display_number', 'normalized_number', 'origin_key', 'customer_request_id', 'proposal_id', 'work_order_id', 'created_at'];

    protected $attributes = ['status' => 'open'];

    protected $hidden = ['closure_reason', 'closed_by_membership_id', 'origin_key', 'commercial_changes', 'planning_changes', 'internal_assignee_id', 'internal_delivery_date'];

    protected function casts(): array
    {
        return ['status' => ServiceCaseStatus::class, 'closed_at' => 'immutable_datetime', 'commercial_changes' => 'array', 'planning_changes' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $case) {
            throw_unless($case->getRawOriginal('status') === 'open', AuthorizationException::class);
            foreach (['owner_id', 'customer_id', 'display_number', 'normalized_number', 'origin_key', 'customer_request_id', 'proposal_id', 'work_order_id'] as $field) {
                throw_if($case->getOriginal($field) !== null && $case->isDirty($field), AuthorizationException::class);
            }
        });
        static::deleting(fn () => throw new AuthorizationException);
    }

    public function isOpen(): bool
    {
        return $this->status === ServiceCaseStatus::Open;
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'closed_by_membership_id');
    }

    public static function enabled(): bool
    {
        return app(TenantContext::class)->tenant()->service_case_format !== null;
    }

    public static function navigation(): bool
    {
        return self::enabled() && config('ui.service_cases');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function internalAssignee(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'internal_assignee_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'owner_id');
    }

    public function customerRequest(): BelongsTo
    {
        return $this->belongsTo(CustomerRequest::class);
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }
}
