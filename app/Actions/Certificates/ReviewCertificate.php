<?php

namespace App\Actions\Certificates;

use App\Enums\FilePurpose;
use App\Enums\TechnicalClassification;
use App\Models\Certificate;
use App\Models\CertificateReviewEvent;
use App\Models\CertificateRevision;
use App\Models\StoredFile;
use App\Models\TechnicalAuthorization;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Authorization\TechnicalAuthorizationResolver;
use App\Services\Certificates\CertificateContent;
use App\Services\Certificates\CertificateReviewReadiness;
use App\Services\Documents\PdfRenderer;
use App\Services\Files\PrivateFiles;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class ReviewCertificate
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private TenantContext $context,
        private ActivityRecorder $audit,
        private CertificateReviewReadiness $readiness,
        private PrivateFiles $files,
        private PdfRenderer $renderer,
        private TechnicalAuthorizationResolver $authorizations,
        private PrepareCertificateIdentification $identification,
    ) {}

    public function submit(User $actor, Certificate $record, string $fingerprint): CertificateRevision
    {
        $revision = $this->identification->execute($actor, $record, $fingerprint);
        $fingerprint = $revision->workflowFingerprint();
        // Rendering occurs before the transaction. The content and workflow fingerprint
        // are checked again under the tenant lock before linking the candidate.
        $this->readiness->assertReady($revision);
        $bytes = $revision->generation_mode === 'native'
            ? $this->renderer->renderCertificateDraft($revision)
            : $this->files->read($actor, $revision->sourcePdf->identifier)[1];
        $this->files->storeCertificateCandidate($actor, $revision, $bytes, function (CertificateRevision $locked, StoredFile $file) use ($actor, $fingerprint) {
            $this->expect($locked, $fingerprint, 'draft');
            $this->readiness->assertReady($locked);
            if ($locked->generation_mode === 'imported' && ! hash_equals($locked->source_pdf_sha256, $file->sha256)) {
                $this->invalid('O PDF recebido mudou durante o envio. Confira a revisão.');
            }
            $locked->files()->create(['customer_id' => $locked->customer_id, 'stored_file_id' => $file->id, 'purpose' => 'candidate_pdf']);
            $this->event($actor, $locked, $file, 'submitted', content: CertificateContent::snapshot($locked));
            $this->transition($locked, 'awaiting_approval', ['candidate_file_id' => $file->id]);
        });

        return Certificate::query()->findOrFail($record->id)->workingRevision()->firstOrFail();
    }

    public function check(User $actor, Certificate $record, string $fingerprint): CertificateRevision
    {
        return $this->transaction->run(function () use ($actor, $record, $fingerprint) {
            $revision = $this->lock($actor, $record, 'review', $fingerprint, 'awaiting_approval');
            if ($revision->checked_event_id !== null) {
                $this->invalid('Este candidato já foi conferido.');
            }
            $this->readiness->assertReady($revision);
            if (! $revision->public_token) {
                $this->invalid('Devolva o candidato anterior e reabra o rascunho para preparar a numeração e o QR.');
            }
            $candidate = $this->candidate($actor, $revision);
            $event = $this->event($actor, $revision, $candidate, 'checked');
            $this->transition($revision, 'awaiting_approval', ['checked_event_id' => $event->id]);

            return $revision->refresh();
        });
    }

    public function approve(User $actor, Certificate $record, string $fingerprint): CertificateRevision
    {
        return $this->transaction->run(function () use ($actor, $record, $fingerprint) {
            $revision = $this->lock($actor, $record, 'approve', $fingerprint, 'awaiting_approval');
            $this->readiness->assertReady($revision);
            if (! $revision->public_token) {
                $this->invalid('Devolva o candidato anterior e reabra o rascunho para preparar a numeração e o QR.');
            }
            $candidate = $this->candidate($actor, $revision);
            $checked = $revision->checkedEvent;
            if (! $checked || $checked->event_type !== 'checked' || ! hash_equals($checked->content_hash, $revision->content_hash) || ! hash_equals($checked->pdf_sha256, $candidate->sha256)) {
                $this->invalid('A conferência deste candidato precisa ser registrada antes da aprovação.');
            }

            $service = $revision->certificate->item->service;
            $authorization = $this->authorizations->current($actor, $service, TechnicalClassification::from($revision->classification));
            abort_unless($authorization, 403);
            $event = $this->event($actor, $revision, $candidate, 'approved', authorization: $authorization);
            $this->transition($revision, 'approved', ['approved_event_id' => $event->id]);

            return $revision->refresh();
        });
    }

    public function returnForCorrection(User $actor, Certificate $record, string $fingerprint, string $reason): CertificateRevision
    {
        return $this->transaction->run(function () use ($actor, $record, $fingerprint, $reason) {
            $revision = $this->lock($actor, $record, 'returnForCorrection', $fingerprint, 'awaiting_approval');
            $reason = $this->reason($reason);
            $candidate = $this->candidate($actor, $revision, verifyBytes: false);
            $this->event($actor, $revision, $candidate, 'returned', reason: $reason);
            $this->transition($revision, 'returned');

            return $revision->refresh();
        });
    }

    public function reopen(User $actor, Certificate $record, string $fingerprint, ?string $reason = null): CertificateRevision
    {
        return $this->transaction->run(function () use ($actor, $record, $fingerprint, $reason) {
            $certificate = Certificate::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('reopen', $certificate);
            $revision = $certificate->workingRevision()->lockForUpdate()->firstOrFail();
            if (! in_array($revision->status, ['returned', 'approved'], true) || ! hash_equals($revision->workflowFingerprint(), $fingerprint)) {
                $this->invalid('A situação do certificado mudou. Reabra a página.');
            }
            if ($revision->status === 'approved') {
                $candidate = $this->candidate($actor, $revision, verifyBytes: false);
                $this->event($actor, $revision, $candidate, 'approval_invalidated', reason: $this->reason($reason ?? ''));
            }
            $this->transition($revision, 'draft', ['candidate_file_id' => null, 'checked_event_id' => null, 'approved_event_id' => null]);
            $this->audit->current($actor, 'certificate.correction_started', 'certificate_revision', $revision->id, after: ['status' => 'draft'], customerId: $revision->customer_id);

            return $revision->refresh();
        });
    }

    private function lock(User $actor, Certificate $record, string $ability, string $fingerprint, string $state): CertificateRevision
    {
        $certificate = Certificate::query()->lockForUpdate()->findOrFail($record->id);
        Gate::forUser($actor)->authorize($ability, $certificate);
        $revision = $certificate->workingRevision()->with('template', 'certificate.item')->lockForUpdate()->firstOrFail();
        $this->expect($revision, $fingerprint, $state);

        return $revision;
    }

    private function expect(CertificateRevision $revision, string $fingerprint, string $state): void
    {
        if ($revision->status !== $state || ! hash_equals($revision->workflowFingerprint(), $fingerprint)) {
            $this->invalid('A situação ou o conteúdo mudou. Reabra o certificado.');
        }
    }

    private function candidate(User $actor, CertificateRevision $revision, bool $verifyBytes = true): StoredFile
    {
        $candidate = $revision->candidate;
        $submitted = $revision->reviewEvents()->where('event_type', 'submitted')->where('candidate_file_id', $revision->candidate_file_id)->first();
        if (! $candidate || ! $submitted || $candidate->purpose !== FilePurpose::CertificateCandidate || $candidate->status !== 'ready'
            || ! hash_equals($submitted->content_hash, $revision->content_hash) || ! hash_equals($submitted->pdf_sha256, $candidate->sha256)) {
            $this->invalid('O PDF candidato não corresponde ao conteúdo encaminhado.');
        }
        if ($revision->generation_mode === 'imported' && ! hash_equals($revision->source_pdf_sha256 ?? '', $candidate->sha256)) {
            $this->invalid('O PDF candidato diverge do arquivo original importado.');
        }
        if ($verifyBytes) {
            $this->files->read($actor, $candidate->identifier);
        }

        return $candidate;
    }

    private function event(User $actor, CertificateRevision $revision, StoredFile $candidate, string $type, ?string $reason = null, ?TechnicalAuthorization $authorization = null, ?array $content = null): CertificateReviewEvent
    {
        $event = $revision->reviewEvents()->create([
            'customer_id' => $revision->customer_id, 'candidate_file_id' => $candidate->id,
            'event_type' => $type, 'actor_membership_id' => $this->context->membership()->id,
            'content_hash' => $revision->content_hash, 'pdf_sha256' => $candidate->sha256,
            'technical_authorization_id' => $authorization?->id, 'authorization_snapshot' => $authorization?->only(['id', 'tenant_user_id', 'service_id', 'classification', 'valid_from', 'valid_until', 'scope_notes', 'granted_by_membership_id', 'evidence_file_id']),
            'content_snapshot' => $content, 'reason' => $reason, 'occurred_at' => now('UTC'),
        ]);
        $this->audit->current($actor, 'certificate.'.$type, 'certificate_review_event', $event->id, after: [
            'certificate_revision_id' => $revision->id, 'content_hash' => $event->content_hash,
            'pdf_sha256' => $event->pdf_sha256, 'technical_authorization_id' => $event->technical_authorization_id,
        ], customerId: $revision->customer_id);

        return $event;
    }

    private function transition(CertificateRevision $revision, string $to, array $values = []): void
    {
        $updated = CertificateRevision::query()->whereKey($revision->id)->transition($revision->status, $to, $values);
        if ($updated !== 1) {
            $this->invalid('O certificado mudou durante a operação.');
        }
    }

    private function reason(string $reason): string
    {
        return Validator::make(['reason' => trim($reason)], ['reason' => 'required|string|max:10000'])->validate()['reason'];
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['review' => $message]);
    }
}
