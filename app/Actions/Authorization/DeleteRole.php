<?php

namespace App\Actions\Authorization;

use App\Models\Role;
use App\Models\RolePermission;
use App\Models\TenantUserRole;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class DeleteRole
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private ActivityRecorder $audit,
        private TenantContext $context,
    ) {}

    /** @param Role|list<int|string> $role */
    public function impact(User $actor, Role|array $role): array
    {
        return $this->snapshot($actor, $role, false)['impact'];
    }

    /** @param Role|list<int|string> $role */
    public function execute(User $actor, Role|array $role, string $confirmation): void
    {
        $this->transaction->run(function () use ($actor, $role, $confirmation) {
            $snapshot = $this->snapshot($actor, $role, true);
            if (! hash_equals($snapshot['impact']['fingerprint'], $confirmation)) {
                throw ValidationException::withMessages(['role' => 'Os perfis ou seus usuários mudaram. Confira o impacto antes de confirmar novamente.']);
            }

            $ids = array_keys($snapshot['before']);
            TenantUserRole::whereIn('role_id', $ids)->delete();
            RolePermission::whereIn('role_id', $ids)->delete();
            Role::whereKey($ids)->delete();

            foreach ($snapshot['before'] as $id => $before) {
                $this->audit->internal($actor, $this->context->tenant(), $this->context->membership(), 'role.deleted', 'role', $id, $before);
            }
        });
    }

    private function snapshot(User $actor, Role|array $selection, bool $lock): array
    {
        $ids = $selection instanceof Role ? [$selection->id] : $selection;
        throw_if($ids === [] || ! array_is_list($ids), AuthorizationException::class);
        foreach ($ids as $id) {
            throw_unless((is_int($id) || is_string($id)) && (int) $id > 0 && (string) (int) $id === (string) $id, AuthorizationException::class);
        }

        $roles = Role::whereKey($ids)->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get();
        throw_unless($roles->count() === count($ids), AuthorizationException::class);
        Gate::forUser($actor)->authorize('deleteMany', [Role::class, $roles]);

        $before = [];
        $assigned = [];
        $active = [];
        foreach ($roles as $role) {
            $members = $role->membershipAssignments->pluck('tenant_user_id')->sort()->values()->all();
            $assigned += array_fill_keys($members, true);
            if ($role->active) {
                $active += array_fill_keys($members, true);
            }
            $before[$role->id] = [
                'name' => $role->name, 'active' => $role->active,
                'membership_ids' => $members,
                'permission_ids' => $role->permissionAssignments->pluck('permission_id')->sort()->values()->all(),
                'affected' => count($members),
            ];
        }

        // Exclude the whole selection before checking which members retain active roles.
        $remaining = TenantUserRole::whereIn('tenant_user_id', array_keys($active))->whereNotIn('role_id', $ids)
            ->whereHas('role', fn ($query) => $query->where('active', true))->distinct()->pluck('tenant_user_id')->all();
        $without = array_values(array_diff(array_keys($active), $remaining));
        foreach ($before as $id => $data) {
            $before[$id]['without_active_role'] = $data['active'] ? count(array_intersect($data['membership_ids'], $without)) : 0;
        }

        return [
            'before' => $before,
            'impact' => [
                'names' => array_column($before, 'name'),
                'count' => count($assigned), 'without' => count($without),
                'fingerprint' => hash('sha256', json_encode([$this->context->tenantId(), $before, $without], JSON_THROW_ON_ERROR)),
            ],
        ];
    }
}
