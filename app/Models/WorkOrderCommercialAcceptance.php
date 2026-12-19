<?php

namespace App\Models;

use App\Models\Builders\ExecutionRecordBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class WorkOrderCommercialAcceptance extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['customer_id', 'work_order_id', 'proposal_id', 'proposal_revision_id', 'proposal_decision_id', 'planning_changed', 'planning_hash'];

    protected function casts(): array
    {
        return ['planning_changed' => 'boolean'];
    }

    public function newEloquentBuilder($query): ExecutionRecordBuilder
    {
        return new ExecutionRecordBuilder($query);
    }

    public function decision(): BelongsTo
    {
        return $this->belongsTo(ProposalDecision::class, 'proposal_decision_id');
    }

    public function proposalRevision(): BelongsTo
    {
        return $this->belongsTo(ProposalRevision::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(WorkOrderCommercialApplication::class, 'acceptance_id');
    }

    public function latestApplication(): HasOne
    {
        return $this->hasOne(WorkOrderCommercialApplication::class, 'acceptance_id')->latestOfMany();
    }
}
