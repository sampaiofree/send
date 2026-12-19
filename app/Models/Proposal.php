<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProposal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Proposal extends Model
{
    use BelongsToProposal;

    protected $fillable = ['customer_id', 'created_by_membership_id', 'registration_key'];

    protected $hidden = ['registration_key'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function number(): BelongsTo
    {
        return $this->belongsTo(DocumentNumber::class, 'document_number_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ProposalRevision::class);
    }

    public function customerRequests(): BelongsToMany
    {
        return $this->belongsToMany(CustomerRequest::class, 'customer_request_conversions');
    }

    public function workOrder(): HasOne
    {
        return $this->hasOne(WorkOrder::class, 'source_proposal_id');
    }

    public function draftRevision(): HasOne
    {
        return $this->hasOne(ProposalRevision::class)->where('status', 'draft');
    }

    public function latestRevision(): HasOne
    {
        return $this->hasOne(ProposalRevision::class)->ofMany('revision_no', 'max');
    }

    public function currentRevision(): BelongsTo
    {
        return $this->belongsTo(ProposalRevision::class, 'current_revision_id');
    }

    public function draftData(): array
    {
        return ['customer_id' => $this->customer_id] + $this->draftRevision->formData();
    }

    public function fingerprint(): string
    {
        return $this->draftRevision->fingerprint();
    }
}
