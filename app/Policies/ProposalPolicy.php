<?php

namespace App\Policies;

use App\Enums\PermissionKey;
use App\Models\Proposal;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Authorization\PermissionResolver;
use App\Services\Proposals\SharedProposalPdf;
use App\Services\Tenancy\TenantContext;

final readonly class ProposalPolicy
{
    public function __construct(private PermissionResolver $permissions, private TenantContext $context) {}

    public function viewAny(User $actor): bool
    {
        return $this->permissions->activeMembership($actor) !== null
            && SharedProposalPdf::permitted($this->context->tenant()->slug)
            && ($this->permissions->allows($actor, PermissionKey::ProposalsManage) || $this->permissions->allows($actor, PermissionKey::ProposalsRecordDecision));
    }

    public function view(User $actor, Proposal $proposal): bool
    {
        return $this->viewAny($actor) && $proposal->tenant_id === $this->context->tenantId();
    }

    private function active(Proposal $proposal): bool
    {
        return ! $proposal->serviceCase()->where('status', '!=', 'open')->exists();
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

    public function linkDraft(User $actor, Proposal $proposal): bool
    {
        return $this->create($actor) && $this->view($actor, $proposal) && $actor->can('create', WorkOrder::class) && $this->active($proposal);
    }

    public function delete(User $actor, Proposal $proposal): bool
    {
        return false;
    }
}
