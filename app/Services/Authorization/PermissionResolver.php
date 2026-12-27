<?php

namespace App\Services\Authorization;

use App\Enums\PermissionKey;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class PermissionResolver
{
    private bool $rendering = false;

    private array $renderMemberships = [];

    private array $renderKeys = [];

    public function __construct(private TenantContext $context) {}

    /** A list render projects the same permissions for every row. Mutations and downloads use fresh checks. */
    public function isRendering(): bool
    {
        return $this->rendering;
    }

    public function beginListRender(): void
    {
        $this->endListRender();
        $this->rendering = true;
    }

    public function endListRender(): void
    {
        $this->rendering = false;
        $this->renderMemberships = [];
        $this->renderKeys = [];
    }

    public function activeMembership(User $actor): ?TenantMembership
    {
        try {
            $membership = $this->context->membership();
            $tenantId = $this->context->tenantId();
        } catch (AuthorizationException) {
            return null;
        }

        if ($membership->user_id !== $actor->getKey()) {
            return null;
        }

        $key = $tenantId.':'.$membership->id.':'.$actor->getKey();
        if ($this->rendering && array_key_exists($key, $this->renderMemberships)) {
            return $this->renderMemberships[$key];
        }
        $resolved = TenantMembership::query()->authorizedFor($actor)->where('tenant_id', $tenantId)->whereKey($membership->id)->first();
        if ($this->rendering) {
            $this->renderMemberships[$key] = $resolved;
        }

        return $resolved;
    }

    /** @return list<string> */
    public function effectiveKeys(User $actor): array
    {
        $membership = $this->activeMembership($actor);

        if (! $membership) {
            return [];
        }

        if ($this->rendering) {
            return $this->renderKeys[$membership->id] ??= $this->membershipKeys($membership, true);
        }

        return $this->membershipKeys($membership, true);
    }

    public function allowsMembership(TenantMembership $membership, PermissionKey $permission): bool
    {
        return $membership->tenant_id === $this->context->tenantId()
            && $this->hasCurrentGrant($membership, $permission);
    }

    /** An approval made in a restricted role must not inherit full owner access at publication. */
    public function allowsRecordedApproval(TenantMembership $membership, ?int $actingRoleId): bool
    {
        if (! $this->allowsMembership($membership, PermissionKey::CertificatesApprove)) {
            return false;
        }

        return $actingRoleId === null || ($this->context->tenant()->owner_membership_id === $membership->id
            && $this->roleGrants($membership->tenant_id, $actingRoleId)
                ->where('permission.key', PermissionKey::CertificatesApprove->value)->exists());
    }

    /** Read the existing grant for an identified membership without activating it. */
    public function hasCurrentGrant(TenantMembership $membership, PermissionKey $permission): bool
    {
        return TenantMembership::query()->authorizedFor($membership->user)->whereKey($membership->id)->where('tenant_id', $membership->tenant_id)->exists()
            && in_array($permission->value, $this->membershipKeys($membership), true);
    }

    private function membershipKeys(TenantMembership $membership, bool $acting = false): array
    {
        $owner = $acting ? $this->context->isOwner() : $membership->tenant()->where('owner_membership_id', $membership->id)->exists();
        if ($owner && (! $acting || $this->context->actingRoleId() === null)) {
            return array_column(PermissionKey::cases(), 'value');
        }

        $grants = $this->roleGrants($membership->tenant_id, $owner ? $this->context->actingRoleId() : null);
        if (! $owner) {
            $grants->where('assignment.tenant_user_id', $membership->id);
        }

        return $grants->distinct()->pluck('permission.key')
            ->filter(fn (string $key) => PermissionKey::tryFrom($key) !== null)->values()->all();
    }

    /** Candidate eligibility uses the member's grants. The acting user's authority is checked separately. */
    public function membersWith(PermissionKey $permission): Builder
    {
        $tenantId = $this->context->tenantId();
        $assigned = $this->roleGrants($tenantId)->where('permission.key', $permission->value)
            ->select('assignment.tenant_user_id');

        return TenantMembership::query()->where('tenant_id', $tenantId)->withActiveAccess()
            ->where(fn (Builder $members) => $members->whereIn('id', $assigned)
                ->orWhereHas('tenant', fn (Builder $tenant) => $tenant->whereColumn('tenants.owner_membership_id', 'tenant_user.id')));
    }

    private function roleGrants(int $tenantId, ?int $actingRoleId = null): QueryBuilder
    {
        // Every join across tenant-owned tables includes the tenant column.
        $roles = DB::table('roles as role')->where('role.tenant_id', $tenantId);
        if ($actingRoleId !== null) {
            $roles->where('role.id', $actingRoleId);
        } else {
            $roles->join('tenant_user_role as assignment', function (JoinClause $join) {
                $join->on('role.id', '=', 'assignment.role_id')
                    ->on('role.tenant_id', '=', 'assignment.tenant_id');
            });
        }

        return $roles
            ->join('role_permission as grant', function (JoinClause $join) {
                $join->on('grant.role_id', '=', 'role.id')
                    ->on('grant.tenant_id', '=', 'role.tenant_id');
            })
            ->join('permissions as permission', 'permission.id', '=', 'grant.permission_id')
            ->where('role.active', true);
    }

    public function allows(User $actor, PermissionKey $permission): bool
    {
        return in_array($permission->value, $this->effectiveKeys($actor), true);
    }

    /** @param list<string> $keys */
    public function canDelegate(User $actor, array $keys): bool
    {
        return $this->activeMembership($actor) !== null
            && array_diff($keys, $this->delegableKeys($actor)) === [];
    }

    /** @return list<string> Includes inert historical grants retained on custom roles. */
    public function delegableKeys(User $actor): array
    {
        return [...$this->effectiveKeys($actor), ...PermissionKey::RETIRED];
    }
}
