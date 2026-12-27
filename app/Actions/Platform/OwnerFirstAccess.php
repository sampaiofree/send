<?php

namespace App\Actions\Platform;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\InitialPassword;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class OwnerFirstAccess
{
    public function __construct(private ActivityRecorder $audit, private InitialPassword $passwords) {}

    public function initialize(User $user): string
    {
        throw_if($user->exists || $user->is_platform_admin || ! DB::transactionLevel(), AuthorizationException::class);

        return $this->passwords->issue($user);
    }

    /** @return array{email: string, password: string} */
    public function reissue(User $operator, Tenant $tenant): array
    {
        return DB::transaction(function () use ($operator, $tenant) {
            $tenant = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($operator)->authorize('inviteAdministrator', $tenant);
            $member = $tenant->memberships()->whereKey($tenant->owner_membership_id)->eligibleOwner()->lockForUpdate()->first();
            throw_unless($member && $tenant->status === TenantStatus::Active, AuthorizationException::class);
            $owner = $member->user()->whereNotNull('initial_password_hash')->whereNull('disabled_at')
                ->where('is_platform_admin', false)->lockForUpdate()->first();
            throw_unless($owner && $owner->memberships()->count() === 1, AuthorizationException::class);
            $password = $this->passwords->issue($owner);
            $this->audit->platform($operator, $tenant, 'tenant.initial_password_reissued', 'tenant_user', $member->id);

            return ['email' => $owner->email, 'password' => $password];
        });
    }
}
