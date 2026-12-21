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

    private ?int $actingRoleId = null;

    private string $modeRevision = 'initial';

    public function sessionKey(): string
    {
        return "acting.{$this->membership()->user_id}.{$this->tenantId()}";
    }

    public function resumeMode(): void
    {
        if ($this->isOwner()) {
            $state = session($this->sessionKey());
            if ($state !== null) {
                $this->actingRoleId = $state['role_id'];
                $this->modeRevision = $state['revision'];
            }
        }
    }

    public function modeStamp(): string
    {
        return hash('sha256', implode(':', [session()->getId(), $this->membership()->id, $this->modeRevision, $this->actingRoleId]));
    }

    public function actingRoleId(): ?int
    {
        return $this->actingRoleId;
    }

    public function isOwner(): bool
    {
        return $this->membership !== null && $this->tenant()->owner_membership_id === $this->membership->id;
    }

    public function hasFullAccess(): bool
    {
        return $this->isOwner() && $this->actingRoleId === null;
    }

    /**
     * Establish an operational context from an authenticated actor and an
     * explicit tenant selection. Selection alone grants no authority.
     */
    public function activate(User $actor, Tenant|string $selection, ?int $actingRoleId = null): void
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
        if ($actingRoleId !== null && ! $this->isOwner()) {
            $this->clear();
            throw new AuthorizationException;
        }
        $this->actingRoleId = $actingRoleId;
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
        $this->actingRoleId = null;
        $this->modeRevision = 'initial';
    }
}
