<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProposal;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Proposal extends Model
{
    use BelongsToProposal;

    public const DRAFT_APPROVAL_BLOCKER = 'Há alterações comerciais pendentes. Emita a nova revisão e registre o aceite do cliente sobre ela para gerar a OS.';

    public const DRAFT_DELIVERY_BLOCKER = 'O envio desta versão está bloqueado. Emita a nova revisão para enviar a proposta atualizada.';

    protected $fillable = ['customer_id', 'created_by_membership_id', 'registration_key'];

    protected $hidden = ['registration_key'];

    protected function casts(): array
    {
        return ['cancelled_at' => 'immutable_datetime'];
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'cancelled_by_membership_id');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function draftBlocksApproval(): bool
    {
        // Earlier versions of the case editor stored changes separately until the draft was prepared.
        return $this->current_revision_id !== null
            && ($this->draftRevision()->exists() || $this->serviceCase()->whereNotNull('commercial_changes')->exists())
            && ! $this->workOrder()->exists();
    }

    private function summaryRevision(): ?ProposalRevision
    {
        return $this->relationLoaded('latestRevision') ? $this->latestRevision : ($this->draftRevision ?? $this->currentRevision);
    }

    public function displayStatus(): ?string
    {
        return $this->isCancelled() ? 'cancelled' : $this->summaryRevision()?->displayStatus();
    }

    public function statusLabel(): string
    {
        return $this->isCancelled() ? 'Cancelada' : ($this->summaryRevision()?->statusLabel() ?? '—');
    }

    public function statusColor(): string
    {
        return $this->isCancelled() ? 'gray' : ($this->summaryRevision()?->statusColor() ?? 'gray');
    }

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
        return $this->requestLinks()->wherePivot('link_type', 'conversion');
    }

    public function requestLinks(): BelongsToMany
    {
        return $this->belongsToMany(CustomerRequest::class, 'customer_request_conversions');
    }

    public function serviceCase(): HasOne
    {
        return $this->hasOne(ServiceCase::class);
    }

    public function scopePendingFirstAcceptance(Builder $query): Builder
    {
        $today = now(app(TenantContext::class)->tenant()->timezone)->toDateString();

        return $query->whereNull('proposals.cancelled_at')
            ->whereDoesntHave('serviceCase', fn ($case) => $case->whereNotNull('closed_at'))
            ->whereDoesntHave('workOrder', fn ($order) => $order->where('origin', 'proposal'))
            ->where(fn ($pending) => $pending->whereHas('draftRevision', fn ($revision) => $revision->select('id'))
                ->orWhereHas('currentRevision', fn ($revision) => $revision->select('id')->where('status', 'awaiting_approval')->where('valid_until', '>=', $today)));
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
