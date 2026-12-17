<?php

namespace App\Services\Audit;

use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ActivityRecorder
{
    public function platform(User $actor, Tenant $tenant, string $action, string $subject, int $subjectId, array $before = [], array $after = [], array $context = []): void
    {
        $this->record($actor, $tenant, null, 'platform', $action, $subject, $subjectId, $before, $after, $context);
    }

    public function internal(User $actor, Tenant $tenant, TenantMembership $membership, string $action, string $subject, int $subjectId, array $before = [], array $after = [], array $context = []): void
    {
        $this->record($actor, $tenant, $membership, 'internal', $action, $subject, $subjectId, $before, $after, $context);
    }

    public function bootstrap(User $actor): void
    {
        $this->record($actor, null, null, 'system', 'platform.admin_bootstrapped', 'user', $actor->id, [], [], []);
    }

    private function record(User $actor, ?Tenant $tenant, ?TenantMembership $membership, string $actorType, string $action, string $subject, int $subjectId, array $before, array $after, array $context): void
    {
        DB::table('activity_logs')->insert([
            'tenant_id' => $tenant?->id,
            'actor_user_id' => $actor->id,
            'actor_membership_id' => $membership?->id,
            'actor_type' => $actorType,
            'action' => $action,
            'subject_type' => $subject,
            'subject_id' => $subjectId,
            'before_data' => $before === [] ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after_data' => $after === [] ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'context' => $context === [] ? null : json_encode($context, JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
        ]);
    }
}
