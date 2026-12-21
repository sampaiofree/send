<?php

namespace App\Actions\Authorization;

use App\Models\Role;
use App\Models\TenantUserRole;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class DeleteRole
{
    public function __construct(private AuthorizationTransaction $transaction, private ActivityRecorder $audit) {}

    public function impact(User $actor, Role $role): array
    {
        Gate::forUser($actor)->authorize('delete', $role);
        $assigned = $role->membershipAssignments()->orderBy('tenant_user_id')->pluck('tenant_user_id')->all();
        $remaining = TenantUserRole::whereIn('tenant_user_id', $assigned)->where('role_id', '<>', $role->id)
            ->whereHas('role', fn ($q) => $q->where('active', true))->distinct()->pluck('tenant_user_id')->all();
        $without = $role->active ? array_values(array_diff($assigned, $remaining)) : [];
        $grants = $role->permissionAssignments()->orderBy('permission_id')->pluck('permission_id')->all();

        return [
            'count' => count($assigned), 'without' => count($without),
            'fingerprint' => hash('sha256', json_encode([$role->tenant_id, $role->id, $role->name, $role->active, $assigned, $without, $grants], JSON_THROW_ON_ERROR)),
        ];
    }

    public function execute(User $actor, Role $role, string $confirmation): void
    {
        $this->transaction->run(function () use ($actor, $role, $confirmation) {
            $role = Role::whereKey($role->id)->lockForUpdate()->firstOrFail();
            $impact = $this->impact($actor, $role);
            if (! hash_equals($impact['fingerprint'], $confirmation)) {
                throw ValidationException::withMessages(['role' => 'O perfil ou seus usuários mudaram. Confira o impacto antes de confirmar novamente.']);
            }
            $before = [
                'name' => $role->name,
                'membership_ids' => $role->membershipAssignments()->pluck('tenant_user_id')->all(),
                'permission_ids' => $role->permissionAssignments()->pluck('permission_id')->all(),
                'affected' => $impact['count'], 'without_active_role' => $impact['without'],
            ];
            $role->membershipAssignments()->delete();
            $role->permissionAssignments()->delete();
            $role->delete();
            $this->audit->current($actor, 'role.deleted', 'role', $role->id, $before);
        });
    }
}
