<?php

namespace App\Actions\Certificates;

use App\Models\Certificate;
use App\Models\CertificateRevision;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class CancelCertificateRevision
{
    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit) {}

    public function execute(User $actor, Certificate $record, int $revisionId, string $reason): CertificateRevision
    {
        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => 'required|string|max:10000'])->validate();

        return $this->transaction->run(function () use ($actor, $record, $revisionId, $reason) {
            $certificate = Certificate::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('cancel', $certificate);
            $revision = $certificate->revisions()->lockForUpdate()->findOrFail($revisionId);
            if ($revision->status === 'cancelled' && $revision->reviewEvents()->where('event_type', 'cancelled')->where('reason', $reason)->exists()) {
                return $revision;
            }
            if ($certificate->current_published_revision_id !== $revision->id || $revision->status !== 'published') {
                throw ValidationException::withMessages(['reason' => 'Somente a revisão publicada vigente pode ser cancelada. Confira a situação atual.']);
            }
            $event = $revision->reviewEvents()->create([
                'customer_id' => $revision->customer_id, 'candidate_file_id' => $revision->candidate_file_id,
                'event_type' => 'cancelled', 'actor_membership_id' => $this->context->membership()->id,
                'content_hash' => $revision->content_hash, 'pdf_sha256' => $revision->pdf_sha256,
                'reason' => $reason, 'occurred_at' => now('UTC'),
            ]);
            throw_unless(CertificateRevision::query()->whereKey($revision->id)->transition('published', 'cancelled') === 1, AuthorizationException::class);
            throw_unless(Certificate::query()->whereKey($certificate->id)->clearPublished($revision->id) === 1, AuthorizationException::class);
            $this->audit->current($actor, 'certificate.cancelled', 'certificate_review_event', $event->id,
                ['status' => 'published'], ['status' => 'cancelled', 'certificate_revision_id' => $revision->id, 'reason' => $reason], customerId: $revision->customer_id);

            return $revision->refresh();
        });
    }
}
