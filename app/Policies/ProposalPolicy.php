<?php

namespace App\Policies;

use App\Enums\PermissionKey;
use App\Models\Proposal;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;

final readonly class ProposalPolicy
{
    public function __construct(private PermissionResolver $permissions, private TenantContext $context) {}

    public function viewAny(User $actor): bool
    {
        return $this->permissions->activeMembership($actor) !== null
            && ($this->permissions->allows($actor, PermissionKey::ProposalsManage) || $this->permissions->allows($actor, PermissionKey::ProposalsRecordDecision));
    }

    public function view(User $actor, Proposal $proposal): bool
    {
        return $this->viewAny($actor) && $proposal->tenant_id === $this->context->tenantId();
    }

    private function active(Proposal $proposal): bool
    {
        return ! $proposal->isCancelled() && Proposal::whereKey($proposal->id)->whereNull('cancelled_at')
            ->whereDoesntHave('serviceCase', fn ($case) => $case->whereNotNull('closed_at'))->exists();
    }

    public function cancel(User $actor, Proposal $proposal): bool
    {
        return $this->create($actor) && $this->view($actor, $proposal) && $this->active($proposal)
            && ! $proposal->revisions()->where('status', 'approved')->exists();
    }

    public function share(User $actor, Proposal $proposal): bool
    {
        return $this->view($actor, $proposal) && $this->permissions->allows($actor, PermissionKey::ProposalsShare) && $this->active($proposal);
    }

    public function deliveryHistory(User $actor, Proposal $proposal): bool
    {
        return $this->view($actor, $proposal) && $this->permissions->allows($actor, PermissionKey::ProposalsDeliveryHistory);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor) && $this->permissions->allows($actor, PermissionKey::ProposalsManage);
    }

    public function update(User $actor, Proposal $proposal): bool
    {
        return $this->create($actor) && $this->view($actor, $proposal) && ($proposal->draft_revision_exists ?? $proposal->draftRevision()->exists()) && $this->active($proposal);
    }

    /** Assign available equipment without changing the commercial document. */
    public function assignEquipment(User $actor, Proposal $proposal): bool
    {
        return $this->create($actor) && $this->view($actor, $proposal)
            && Proposal::whereKey($proposal->id)->pendingFirstAcceptance()
                ->whereHas('serviceCase', fn ($query) => $query->whereNull('closed_at')->whereNull('work_order_id')
                    ->where('customer_id', $proposal->customer_id))->exists();
    }

    public function issue(User $actor, Proposal $proposal): bool
    {
        return $this->create($actor) && $this->view($actor, $proposal) && $this->active($proposal);
    }

    public function revise(User $actor, Proposal $proposal): bool
    {
        return $this->create($actor) && $this->view($actor, $proposal) && $proposal->current_revision_id !== null && $this->active($proposal);
    }

    public function recordDecision(User $actor, Proposal $proposal): bool
    {
        return $this->view($actor, $proposal) && $this->permissions->allows($actor, PermissionKey::ProposalsRecordDecision) && $this->active($proposal);
    }

    public function delete(User $actor, Proposal $proposal): bool
    {
        return false;
    }
}
