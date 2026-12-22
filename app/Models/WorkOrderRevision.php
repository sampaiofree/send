<?php

namespace App\Models;

use App\Enums\WorkOrderRevisionStatus;
use App\Models\Concerns\BelongsToWorkOrderPlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class WorkOrderRevision extends Model
{
    use BelongsToWorkOrderPlan;

    public const FIELDS = ['customer_contact_id', 'default_location_id', 'default_location_kind', 'default_location_name', 'scope', 'expected_start_date', 'expected_delivery_date', 'purchase_order_reference', 'notes'];

    protected $fillable = ['default_mode', ...self::FIELDS, 'customer_id', 'work_order_id', 'created_by_membership_id', 'coordinator_membership_id', 'base_revision_id', 'revision_no', 'registration_key', 'change_reason'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'preview_snapshot' => 'array', 'released_at' => 'immutable_datetime', 'abandoned_at' => 'immutable_datetime'];
    }

    public function document(): HasOne
    {
        return $this->hasOne(WorkOrderDocument::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(WorkOrderRevisionItem::class)->orderBy('line_no');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(CustomerLocation::class, 'default_location_id');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function baseRevision(): BelongsTo
    {
        return $this->belongsTo(self::class, 'base_revision_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'created_by_membership_id');
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'released_by_membership_id');
    }

    public function abandoner(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'abandoned_by_membership_id');
    }

    public function discrepancyLinks(): HasMany
    {
        return $this->hasMany(WorkOrderRevisionDiscrepancy::class);
    }

    public function executionLinks(): HasMany
    {
        return $this->hasMany(WorkOrderRevisionExecutionLink::class);
    }

    public function authorizations(): HasMany
    {
        return $this->hasMany(OperationalAuthorization::class);
    }

    public function displayNumber(): string
    {
        return str_pad((string) $this->revision_no, 2, '0', STR_PAD_LEFT);
    }

    public function state(): WorkOrderRevisionStatus
    {
        return WorkOrderRevisionStatus::from($this->status);
    }

    public function planningData(): array
    {
        return $this->workOrder->only('customer_id', 'direct_reason') + $this->only('coordinator_membership_id', ...self::FIELDS) + [
            'items' => $this->items->map(fn ($item) => $item->planningData())->all(),
        ];
    }

    public function modeSettings(): array
    {
        return [$this->default_mode, $this->items->pluck('mode_override', 'id')->all()];
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode([$this->status, $this->change_reason, $this->planningData(), $this->modeSettings(), $this->preview_snapshot,
            $this->discrepancyLinks()->with('discrepancy.latestEvent')->orderBy('discrepancy_id')->get()->map(fn ($link) => [$link->discrepancy_id, $link->discrepancy->latestEvent?->id])->all()], JSON_THROW_ON_ERROR));
    }
}
