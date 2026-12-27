<?php

namespace App\Actions\Platform;

use App\Enums\TenantStatus;
use App\Models\AdministratorInvite;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final class ChangeTenantStatus
{
    public function __construct(private ActivityRecorder $audit) {}

    public function execute(User $actor, Tenant $tenant, TenantStatus $status, string $reason): void
    {
        DB::transaction(function () use ($actor, $tenant, $status, $reason) {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('changeStatus', $tenant);
            $reason = Validator::make(['reason' => trim($reason)], ['reason' => ['required', 'string', 'max:500']])->validate()['reason'];

            if ($tenant->status === $status) {
                return;
            }

            $before = $tenant->status->value;
            $tenant->update(['status' => $status]);
            $revoked = 0;

            if ($status === TenantStatus::Inactive) {
                User::query()->whereNotNull('initial_password_hash')->exclusiveForFirstAccess()
                    ->whereIn('id', $tenant->memberships()->select('user_id'))
                    ->update(['initial_password_expires_at' => now()]);
                $revoked = AdministratorInvite::query()->where('tenant_id', $tenant->id)
                    ->whereNull('claimed_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
            }

            $this->audit->platform($actor, $tenant, 'tenant.status_changed', 'tenant', $tenant->id,
                ['status' => $before], ['status' => $status->value],
                ['reason' => $reason, 'revoked_invites' => $revoked]);
        });
    }
}
