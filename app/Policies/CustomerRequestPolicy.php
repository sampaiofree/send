<?php

namespace App\Policies;

use App\Enums\CustomerRequestStatus as Status;
use App\Enums\PermissionKey as Key;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\ServiceCase;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;

final readonly class CustomerRequestPolicy
{
    public function __construct(private PermissionResolver $permissions, private TenantContext $context) {}

    public function viewAny(User $actor): bool
    {
        return $this->permissions->activeMembership($actor) !== null
            && (app()->runningUnitTests() || (app()->environment('local') && config('ui.preview_enabled') && str_starts_with($this->context->tenant()->slug, 'ui-preview-')))
            && $this->permissions->allows($actor, Key::CustomerRequestsView);
    }

    public function view(User $actor, CustomerRequest $request): bool
    {
        return $this->viewAny($actor) && $request->tenant_id === $this->context->tenantId();
    }

    public function recordCustody(User $actor, CustomerRequest $request): bool
    {
        return $this->view($actor, $request) && $this->permissions->allows($actor, Key::CustodyRecord);
    }

    public function receive(User $actor, CustomerRequest $request): bool
    {
        return $this->recordCustody($actor, $request) && CustomerRequest::query()->whereKey($request->id)->awaitingReceipt()->exists();
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor) && $this->permissions->allows($actor, Key::CustomerRequestsManage);
    }

    public function update(User $actor, CustomerRequest $request): bool
    {
        return $this->view($actor, $request) && $request->status === Status::Draft && $this->permissions->allows($actor, Key::CustomerRequestsManage);
    }

    public function cancel(User $actor, CustomerRequest $request): bool
    {
        if ($request->status !== Status::Draft || ! $this->view($actor, $request)
            || ! $this->permissions->allows($actor, Key::CustomerRequestsCancel)) {
            return false;
        }
        if (! ServiceCase::enabled()) {
            return true;
        }

        $case = ServiceCase::whereCustomerRequestId($request->id)->first();

        return $case && ! $case->proposal_id && ! $case->work_order_id && $case->allowsChanges()
            && (! ServiceCase::navigation() || $actor->can('view', $case));
    }

    public function generateProposal(User $actor): bool
    {
        return $this->viewAny($actor) && $this->permissions->allows($actor, Key::CustomerRequestsConvert) && $actor->can('create', Proposal::class);
    }

    public function convert(User $actor, CustomerRequest $request): bool
    {
        return $this->generateProposal($actor) && $request->tenant_id === $this->context->tenantId() && $request->awaitingProposal()
            && ! ServiceCase::whereCustomerRequestId($request->id)->whereNotNull('closed_at')->exists();
    }

    public function delete(User $actor, CustomerRequest $request): bool
    {
        return false;
    }
}
