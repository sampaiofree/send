<?php

namespace App\Actions\Certificates;

use App\Enums\PermissionKey;
use App\Models\Certificate;
use App\Models\CertificateRevision;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class AssignCertificateDraft
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private TenantContext $context,
        private PermissionResolver $permissions,
        private ActivityRecorder $audit,
    ) {}

    public function run(User $actor, Certificate $certificate, string $workflowFingerprint, string $action, ?int $membershipId = null): CertificateRevision
    {
        return $this->transaction->run(function () use ($actor, $certificate, $workflowFingerprint, $action, $membershipId) {
            abort_unless(in_array($action, ['claim', 'release', 'transfer'], true), 403);
            $certificate = Certificate::query()->lockForUpdate()->findOrFail($certificate->id);
            $revision = $certificate->workingRevision()->lockForUpdate()->firstOrFail();
            $certificate->setRelation('workingRevision', $revision);
            Gate::forUser($actor)->authorize($action.'Draft', $certificate);
            if (! hash_equals($revision->workflowFingerprint(), $workflowFingerprint)) {
                throw ValidationException::withMessages(['revision' => 'O documento mudou. Confira a versão e o responsável atuais.']);
            }
            $next = match ($action) {
                'claim' => $this->context->membership()->id,
                'release' => null,
                'transfer' => $membershipId,
            };
            if ($action === 'transfer' && (! $next || $next === $revision->drafter_membership_id
                || ! $this->permissions->membersWith(PermissionKey::CertificatesDraft)->whereKey($next)->exists())) {
                throw ValidationException::withMessages(['membership_id' => 'Selecione outro elaborador ativo desta empresa.']);
            }

            $before = $revision->only('drafter_membership_id', 'assignment_version');
            $after = ['drafter_membership_id' => $next, 'assignment_version' => $revision->assignment_version + 1];
            $changed = $revision->newQuery()->whereKey($revision->id)->where('status', $revision->status)
                ->where('assignment_version', $revision->assignment_version)
                ->toBase()->update($after + ['updated_at' => now('UTC')->format('Y-m-d H:i:s.u')]);
            if ($changed !== 1) {
                throw ValidationException::withMessages(['revision' => 'O responsável mudou. Confira a versão atual.']);
            }
            $this->audit->current($actor, 'certificate.draft_'.$action, 'certificate_revision', $revision->id, $before, $after, customerId: $revision->customer_id);

            return $revision->refresh();
        });
    }
}
