<?php

namespace App\Models;

use App\Enums\WorkOrderStatus;
use App\Models\Concerns\BelongsToWorkOrderPlan;
use App\Services\WorkOrders\ProposalOperationalPlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

class WorkOrder extends Model
{
    use BelongsToWorkOrderPlan;

    protected $attributes = ['operational_status' => WorkOrderStatus::AwaitingOpening->value];

    protected $hidden = ['cancellation_reason', 'cancelled_by_membership_id'];

    protected $fillable = ['customer_id', 'direct_reason', 'customer_request', 'coordinator_membership_id', 'created_by_membership_id'];

    protected function casts(): array
    {
        return ['operational_status' => WorkOrderStatus::class, 'planning_started_at' => 'immutable_datetime', 'opened_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime'];
    }

    public function planningStartedBy(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'planning_started_by_membership_id');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'completed_by_membership_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function coordinator(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'coordinator_membership_id');
    }

    public function sourceProposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class, 'source_proposal_id');
    }

    public function commercialAcceptances(): HasMany
    {
        return $this->hasMany(WorkOrderCommercialAcceptance::class);
    }

    public function latestCommercialAcceptance(): HasOne
    {
        return $this->hasOne(WorkOrderCommercialAcceptance::class)->latestOfMany();
    }

    public function number(): BelongsTo
    {
        return $this->belongsTo(DocumentNumber::class, 'document_number_id');
    }

    public function initialRevision(): HasOne
    {
        return $this->hasOne(WorkOrderRevision::class)->where('revision_no', 0);
    }

    public function releasedRevision(): BelongsTo
    {
        return $this->belongsTo(WorkOrderRevision::class, 'current_released_revision_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(WorkOrderRevision::class);
    }

    public function draftRevision(): HasOne
    {
        return $this->hasOne(WorkOrderRevision::class)->where('status', 'draft');
    }

    public function currentPlanningRevision(): HasOne
    {
        return $this->hasOne(WorkOrderRevision::class)->where(function ($query) {
            $query->where('status', 'released')->orWhere(fn ($draft) => $draft->where('revision_no', 0)->where('status', 'draft'));
        });
    }

    public function executions(): HasMany
    {
        return $this->hasMany(ServiceExecution::class);
    }

    public function executionItems(): HasMany
    {
        return $this->hasMany(ServiceExecutionItem::class);
    }

    public function executionDiscrepancies(): HasMany
    {
        return $this->hasMany(ExecutionDiscrepancy::class);
    }

    public function custodyEvents(): HasMany
    {
        return $this->hasMany(CustodyHistory::class, 'related_order_id');
    }

    public function planningData(): array
    {
        $revision = $this->initialRevision;

        return $this->only('customer_id', 'direct_reason', 'customer_request', 'coordinator_membership_id') + $revision->only(WorkOrderRevision::FIELDS) + [
            'items' => $revision->items->map(fn ($item) => $item->planningData())->all(),
        ];
    }

    public function fingerprint(): string
    {
        $plan = $this->planningData();
        $plan['mode_settings'] = $this->initialRevision->modeSettings();
        if ($this->source_proposal_id) {
            $plan += ProposalOperationalPlan::documentFields($this->initialRevision);
        }

        return hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR));
    }

    public function lockPlanning(?string $fingerprint): WorkOrderRevision
    {
        $revision = $this->initialRevision()->lockForUpdate()->firstOrFail();
        $revision->setRelation('items', $revision->items()->lockForUpdate()->get());
        $this->setRelation('initialRevision', $revision);
        if ($revision->status !== 'draft' || $this->fingerprint() !== $fingerprint) {
            throw ValidationException::withMessages(['revision' => 'O planejamento mudou. Reabra a OS e confira os dados antes de continuar.']);
        }

        return $revision;
    }
}
