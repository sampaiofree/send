<?php

namespace App\Actions\Platform;

use App\Models\AdministratorInvite;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final class RevokeAdministratorInvites
{
    public function __construct(private ActivityRecorder $audit) {}

    public function execute(User $actor, Tenant $tenant, string $reason): void
    {
        DB::transaction(function () use ($actor, $tenant, $reason) {
            $tenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('inviteAdministrator', $tenant);
            $reason = Validator::make(['reason' => trim($reason)], ['reason' => ['required', 'string', 'max:500']])->validate()['reason'];

            $revoked = AdministratorInvite::query()->where('tenant_id', $tenant->id)
                ->whereNull('claimed_at')->whereNull('revoked_at')->where('expires_at', '>', now())->update(['revoked_at' => now()]);

            if ($revoked > 0) {
                $this->audit->platform($actor, $tenant, 'administrator_invite.revoked', 'tenant', $tenant->id,
                    context: ['reason' => $reason, 'revoked_invites' => $revoked]);
            }
        });
    }
}
