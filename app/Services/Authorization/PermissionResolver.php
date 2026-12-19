<?php

namespace App\Services\Authorization;

use App\Enums\PermissionKey;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class PermissionResolver
{
    public function __construct(private TenantContext $context) {}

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

        return TenantMembership::query()->authorizedFor($actor)
            ->where('tenant_id', $tenantId)->whereKey($membership->id)->first();
    }

    /** @return list<string> */
    public function effectiveKeys(User $actor): array
    {
        $membership = $this->activeMembership($actor);

        if (! $membership) {
            return [];
        }

        return $this->membershipKeys($membership);
    }

    public function allowsMembership(TenantMembership $membership, PermissionKey $permission): bool
    {
        return $membership->tenant_id === $this->context->tenantId()
            && $this->hasCurrentGrant($membership, $permission);
    }

    /** Read the existing grant for an identified membership without activating it. */
    public function hasCurrentGrant(TenantMembership $membership, PermissionKey $permission): bool
    {
        return TenantMembership::query()->authorizedFor($membership->user)->whereKey($membership->id)->where('tenant_id', $membership->tenant_id)->exists()
            && in_array($permission->value, $this->membershipKeys($membership), true);
    }

    private function membershipKeys(TenantMembership $membership): array
    {
        // Every join across tenant-owned tables includes the tenant column.
        // No cache: revoked permissions are reflected on the next check.
        return DB::table('tenant_user_role as assignment')
            ->join('roles as role', function (JoinClause $join) {
                $join->on('role.id', '=', 'assignment.role_id')
                    ->on('role.tenant_id', '=', 'assignment.tenant_id');
            })
            ->join('role_permission as grant', function (JoinClause $join) {
                $join->on('grant.role_id', '=', 'role.id')
                    ->on('grant.tenant_id', '=', 'role.tenant_id');
            })
            ->join('permissions as permission', 'permission.id', '=', 'grant.permission_id')
            ->where('assignment.tenant_id', $membership->tenant_id)
            ->where('assignment.tenant_user_id', $membership->id)
            ->where('role.active', true)
            ->distinct()->pluck('permission.key')
            ->filter(fn (string $key) => PermissionKey::tryFrom($key) !== null)->values()->all();
    }

    public function allows(User $actor, PermissionKey $permission): bool
    {
        return in_array($permission->value, $this->effectiveKeys($actor), true);
    }

    /** @param list<string> $keys */
    public function canDelegate(User $actor, array $keys): bool
    {
        return $this->activeMembership($actor) !== null
            && array_diff($keys, $this->effectiveKeys($actor)) === [];
    }
}
