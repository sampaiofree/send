<?php

namespace App\Actions\Authorization;

use App\Enums\PermissionKey;
use App\Models\CertificatePublicationRequest;
use App\Models\CertificateRevision;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

final readonly class ChangeCertificateApprovalMode
{
    private const REASON = 'O critério de aprovação da empresa mudou. É necessária uma nova aprovação.';

    public function __construct(
        private TenantContext $context,
        private AuthorizationTransaction $transaction,
        private PermissionResolver $permissions,
        private ActivityRecorder $audit,
    ) {}

    /** @return array{professionals:int, approvals:int, token:string} */
    public function preview(User $actor, string $mode): array
    {
        throw_unless($this->context->hasFullAccess() && $this->permissions->activeMembership($actor), AuthorizationException::class);
        $tenant = $this->context->tenant();
        if (! in_array($mode, ['profile', 'service'], true) || $mode === $tenant->certificate_approval_mode) {
            throw ValidationException::withMessages(['mode' => 'Selecione um critério diferente do atual.']);
        }

        $members = $this->permissions->membersWith(PermissionKey::CertificatesApprove)->orderBy('id')->pluck('id');
        $approvals = CertificateRevision::query()->where('status', 'approved')->orderBy('id')->pluck('approved_event_id');
        $impact = [$tenant->id, $actor->id, $tenant->certificate_approval_version, $mode, $members, $approvals];

        return [
            'professionals' => $members->count(),
            'approvals' => $approvals->count(),
            'token' => hash_hmac('sha256', json_encode($impact, JSON_THROW_ON_ERROR), config('app.key')),
        ];
    }

    public function execute(User $actor, string $mode, string $token): void
    {
        $this->transaction->run(function () use ($actor, $mode, $token) {
            $impact = $this->preview($actor, $mode);
            if (! hash_equals($impact['token'], $token)) {
                throw ValidationException::withMessages(['mode' => 'O impacto da alteração mudou. Confira os dados e confirme novamente.']);
            }

            $tenant = $this->context->tenant();
            $before = $tenant->only('certificate_approval_mode', 'certificate_approval_version');
            $after = ['certificate_approval_mode' => $mode, 'certificate_approval_version' => $tenant->certificate_approval_version + 1];
            if ($impact['approvals'] > 0) {
                $this->invalidateApprovals($actor, $impact['approvals']);
            }
            $changed = Tenant::query()->whereKey($tenant->id)->where($before)->toBase()->update($after + ['updated_at' => now('UTC')]);
            throw_unless($changed === 1, AuthorizationException::class);
            $this->audit->current($actor, 'certificate.approval_mode_changed', 'tenant', $tenant->id, $before, $after, [
                'professionals' => $impact['professionals'], 'invalidated_approvals' => $impact['approvals'],
            ]);
            $tenant->refresh();
        });
    }

    private function invalidateApprovals(User $actor, int $expected): void
    {
        $approved = CertificateRevision::query()->where('status', 'approved');
        $revisions = (clone $approved)->select(['id', 'tenant_id', 'customer_id', 'approved_event_id', 'candidate_file_id'])
            ->with('approvedEvent:id,tenant_id,content_hash,pdf_sha256')->orderBy('id')->lockForUpdate()->get();
        throw_unless($revisions->count() === $expected, AuthorizationException::class);
        foreach ($revisions as $revision) {
            $approval = $revision->approvedEvent;
            $event = $revision->reviewEvents()->create([
                'customer_id' => $revision->customer_id, 'candidate_file_id' => $revision->candidate_file_id,
                'event_type' => 'approval_invalidated', 'actor_membership_id' => $this->context->membership()->id,
                'content_hash' => $approval->content_hash, 'pdf_sha256' => $approval->pdf_sha256,
                'reason' => self::REASON, 'occurred_at' => now('UTC'),
            ]);
            $this->audit->internal($actor, $this->context->tenant(), $this->context->membership(),
                'certificate.approval_invalidated', 'certificate_review_event', $event->id,
                after: ['certificate_revision_id' => $revision->id, 'approved_event_id' => $approval->id],
                customerId: $revision->customer_id);
        }

        CertificatePublicationRequest::query()->whereIn('approved_event_id', $revisions->pluck('approved_event_id'))
            ->where('status', 'queued')->update(['status' => 'failed', 'failure_message' => self::REASON]);
        $updated = $approved->whereKey($revisions->modelKeys())->transition('approved', 'awaiting_approval', ['approved_event_id' => null]);
        throw_unless($updated === $expected, AuthorizationException::class);
    }
}
