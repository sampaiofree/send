<?php

namespace App\Services\Audit;

use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class ActivityRecorder
{
    public function current(User $actor, string $action, string $subject, int $subjectId, array $before = [], array $after = [], array $context = [], ?int $customerId = null): void
    {
        $membership = app(PermissionResolver::class)->activeMembership($actor) ?? throw new AuthorizationException;
        $this->internal($actor, app(TenantContext::class)->tenant(), $membership, $action, $subject, $subjectId, $before, $after, $context, $customerId);
    }

    public function authentication(?User $actor, string $action, string $guard): void
    {
        $this->record($actor, null, null, 'system', $action, 'user', $actor?->id, [], [], ['guard' => $guard]);
    }

    public function platform(User $actor, Tenant $tenant, string $action, string $subject, int $subjectId, array $before = [], array $after = [], array $context = []): void
    {
        $this->record($actor, $tenant, null, 'platform', $action, $subject, $subjectId, $before, $after, $context);
    }

    public function internal(User $actor, Tenant $tenant, TenantMembership $membership, string $action, string $subject, int $subjectId, array $before = [], array $after = [], array $context = [], ?int $customerId = null): void
    {
        $current = app(TenantContext::class);
        if ($current->isOwner() && $current->membership()->id === $membership->id) {
            $context += ['mode' => $current->hasFullAccess() ? 'full' : 'profile', 'acting_role_id' => $current->actingRoleId()];
        }
        $this->record($actor, $tenant, $membership, 'internal', $action, $subject, $subjectId, $before, $after, $context, $customerId);
    }

    public function ownerIdentified(Tenant $tenant, TenantMembership $member): void
    {
        $this->record(null, $tenant, null, 'system', 'tenant.owner_defined', 'tenant_user', $member->id, [], [], ['source' => 'backfill']);
    }

    public function bootstrap(User $actor): void
    {
        $this->record($actor, null, null, 'system', 'platform.admin_bootstrapped', 'user', $actor->id, [], [], []);
    }

    public function portal(User $actor, Tenant $tenant, int $customerId, int $linkId, string $action, string $subject, int $subjectId, array $context = []): void
    {
        throw_unless(DB::table('customer_portal_users')->where('tenant_id', $tenant->id)->where('customer_id', $customerId)
            ->where('id', $linkId)->where('user_id', $actor->id)->exists(), AuthorizationException::class);
        $this->record($actor, $tenant, null, 'portal', $action, $subject, $subjectId, [], [], $context, $customerId, $linkId);
    }

    private function record(?User $actor, ?Tenant $tenant, ?TenantMembership $membership, string $actorType, string $action, string $subject, ?int $subjectId, array $before, array $after, array $context, ?int $customerId = null, ?int $portalLinkId = null): void
    {
        throw_unless(in_array($subject, ['service_case', 'message_template', 'proposal_share_link', 'communication_batch', 'communication_delivery', 'tenant', 'tenant_settings', 'tenant_integration', 'administrator_invite', 'user', 'role', 'tenant_user', 'technical_authorization', 'stored_file', 'customer', 'customer_contact', 'customer_location', 'customer_location_type', 'sector_catalog', 'asset_location_movement', 'asset_type', 'asset', 'service', 'service_category', 'document_sequence', 'document_number', 'customer_request', 'proposal', 'work_order', 'work_order_revision', 'operational_authorization', 'service_execution', 'service_execution_item', 'technical_record', 'execution_attachment', 'execution_discrepancy', 'asset_custody_event', 'custody_receipt', 'certificate', 'certificate_revision', 'certificate_review_event', 'certificate_publication_request', 'service_due_record', 'customer_portal_user', 'customer_portal_invite', 'portal_download_batch', 'employee_invite'], true), \InvalidArgumentException::class);
        if ($membership !== null) {
            throw_unless($tenant?->id === $membership->tenant_id && $actor?->id === $membership->user_id, AuthorizationException::class);
        }

        DB::table('activity_logs')->insert([
            'tenant_id' => $tenant?->id,
            'actor_user_id' => $actor?->id,
            'actor_membership_id' => $membership?->id,
            'actor_portal_link_id' => $portalLinkId,
            'actor_type' => $actorType,
            'action' => $action,
            'subject_type' => $subject,
            'subject_id' => $subjectId,
            'customer_id' => $customerId,
            'before_data' => $before === [] ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after_data' => $after === [] ? null : json_encode($after, JSON_THROW_ON_ERROR),
            'context' => $context === [] ? null : json_encode($context, JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
        ]);
    }
}
