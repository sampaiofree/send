<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

final class TenantContext
{
    private ?TenantMembership $membership = null;

    private ?int $tenantId = null;

    /**
     * Establish an operational context from an authenticated actor and an
     * explicit tenant selection. Selection alone grants no authority.
     */
    public function activate(User $actor, Tenant|string $selection): void
    {
        $previousMembershipId = $this->membership?->getKey();
        $this->clear();

        $membership = TenantMembership::query()
            ->authorizedFor($actor)
            ->whereHas('tenant', function (Builder $query) use ($selection) {
                if ($selection instanceof Tenant) {
                    $query->whereKey($selection->getKey());
                } else {
                    $query->where('slug', $selection);
                }
            })
            ->with(['tenant', 'user'])
            ->first();

        // Do not allow a second context in the same request (including
        // a batch of Livewire updates for different pages).
        if (! $membership || ($previousMembershipId !== null && $previousMembershipId !== $membership->getKey())) {
            throw new AuthorizationException;
        }

        $this->membership = $membership;
        $this->tenantId = $membership->tenant_id;
    }

    public function membership(): TenantMembership
    {
        return $this->membership ?? throw new AuthorizationException;
    }

    public function tenant(): Tenant
    {
        return $this->membership()->tenant;
    }

    public function actor(): User
    {
        return $this->membership()->user;
    }

    public function tenantId(): int
    {
        return $this->tenantId ?? throw new AuthorizationException;
    }

    public function clear(): void
    {
        $this->membership = null;
        $this->tenantId = null;
    }
}
