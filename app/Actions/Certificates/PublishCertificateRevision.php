<?php

namespace App\Actions\Certificates;

use App\Enums\DocumentNumberState;
use App\Enums\DocumentType;
use App\Enums\FilePurpose;
use App\Enums\TechnicalClassification;
use App\Jobs\PublishCertificate;
use App\Models\Certificate;
use App\Models\CertificatePublicationRequest;
use App\Models\CertificateReviewEvent;
use App\Models\CertificateRevision;
use App\Models\ExecutionDiscrepancy;
use App\Models\ServiceDueRecord;
use App\Models\StoredFile;
use App\Models\TechnicalAuthorization;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Authorization\TechnicalAuthorizationResolver;
use App\Services\Certificates\CertificateContent;
use App\Services\Certificates\CertificateReviewReadiness;
use App\Services\Certificates\PressureGaugeTemplate;
use App\Services\Files\PrivateFiles;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final readonly class PublishCertificateRevision
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private TenantContext $context,
        private ActivityRecorder $audit,
        private CertificateReviewReadiness $readiness,
        private TechnicalAuthorizationResolver $authorizations,
        private PrivateFiles $files,
    ) {}

    public function request(User $actor, Certificate $record, string $fingerprint): CertificatePublicationRequest
    {
        [$request, $dispatch] = $this->transaction->run(function () use ($actor, $record, $fingerprint) {
            $certificate = Certificate::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('publish', $certificate);
            $revision = $certificate->workingRevision()->lockForUpdate()->firstOrFail();
            if ($revision->status === 'published') {
                return [$revision->publicationRequests()->where('approved_event_id', $revision->approved_event_id)->where('status', 'completed')->firstOrFail(), false];
            }
            if (! hash_equals($revision->workflowFingerprint(), $fingerprint)) {
                $this->invalid('O conteúdo ou a situação mudou. Reabra o certificado.');
            }
            $this->assertPublishable($actor, $revision);
            $request = $revision->publicationRequests()->where('approved_event_id', $revision->approved_event_id)->lockForUpdate()->first();
            if ($request?->isProcessing()) {
                return [$request, false];
            }
            $request ??= $revision->publicationRequests()->make([
                'customer_id' => $revision->customer_id, 'candidate_file_id' => $revision->candidate_file_id,
                'approved_event_id' => $revision->approved_event_id,
            ]);
            $request->fill([
                'request_key' => (string) Str::uuid(), 'requested_by_membership_id' => $this->context->membership()->id,
                'status' => 'queued', 'failure_message' => null, 'completed_at' => null,
            ])->save();
            $this->audit->current($actor, 'certificate.publication_requested', 'certificate_publication_request', $request->id,
                after: ['certificate_revision_id' => $revision->id, 'approved_event_id' => $revision->approved_event_id], customerId: $revision->customer_id);

            return [$request, true];
        });
        if ($dispatch) {
            try {
                PublishCertificate::dispatch($this->context->tenantId(), $actor->id, $request->id, $request->request_key)->onQueue('certificates');
            } catch (Throwable $failure) {
                report($failure);
                $this->recordFailure($actor, $request->id, $request->request_key, 'Não foi possível encaminhar a publicação. Tente novamente.');
                $this->invalid('Não foi possível encaminhar a publicação. Tente novamente.');
            }
        }

        return $request;
    }

    public function process(User $actor, int $requestId, string $requestKey): void
    {
        try {
            $revision = $this->transaction->run(function () use ($actor, $requestId, $requestKey) {
                $request = $this->queued($requestId, $requestKey);
                if (! $request) {
                    return null;
                }
                $revision = CertificateRevision::query()->lockForUpdate()->findOrFail($request->certificate_revision_id);
                $this->matchesRequest($actor, $request, $revision);
                $this->assertPublishable($actor, $revision);

                return $revision;
            });
            if (! $revision) {
                return;
            }
            [$candidate, $bytes] = $this->files->read($actor, $revision->candidate->identifier);
            throw_unless(hash_equals($revision->approvedEvent->pdf_sha256, $candidate->sha256), AuthorizationException::class);

            $this->files->storeCertificateFinal($actor, $revision, $bytes, function (CertificateRevision $locked, StoredFile $final) use ($actor, $requestId, $requestKey) {
                $request = $this->queued($requestId, $requestKey);
                if (! $request) {
                    $this->invalid('A solicitação foi concluída ou substituída.');
                }
                $this->matchesRequest($actor, $request, $locked);
                $approved = $this->assertPublishable($actor, $locked);
                if (! hash_equals($approved->pdf_sha256, $final->sha256)) {
                    $this->invalid('O PDF final não corresponde ao arquivo aprovado.');
                }
                // Recheck the actual candidate bytes at publication, not merely the stored metadata.
                $this->files->read($actor, $locked->candidate->identifier);
                $locked->files()->create(['customer_id' => $locked->customer_id, 'stored_file_id' => $final->id, 'purpose' => 'final_pdf']);
                $publishedAt = now('UTC');
                $member = $this->context->membership()->id;
                $event = $locked->reviewEvents()->create([
                    'customer_id' => $locked->customer_id, 'candidate_file_id' => $locked->candidate_file_id,
                    'actor_membership_id' => $member, 'event_type' => 'published', 'content_hash' => $locked->content_hash,
                    'pdf_sha256' => $final->sha256, 'occurred_at' => $publishedAt,
                ]);
                throw_unless(CertificateRevision::query()->whereKey($locked->id)->transition('approved', 'published', [
                    'final_pdf_file_id' => $final->id, 'pdf_sha256' => $final->sha256,
                    'published_at' => $publishedAt->format('Y-m-d H:i:s.u'), 'published_by_membership_id' => $member,
                ]) === 1, AuthorizationException::class);
                throw_unless(Certificate::query()->whereKey($locked->certificate_id)->markPublished($locked->id) === 1, AuthorizationException::class);
                $due = ServiceDueRecord::query()->create([
                    'customer_id' => $locked->customer_id, 'execution_item_id' => $locked->execution_item_id,
                    'asset_id' => $locked->asset_snapshot['id'], 'service_id' => $locked->service_snapshot['id'],
                    'certificate_revision_id' => $locked->id, 'next_due_date' => $locked->next_due_date,
                    'source' => $locked->due_date_source, 'recurrence_value' => $locked->recurrence_value,
                    'recurrence_unit' => $locked->recurrence_unit, 'notes' => $locked->due_date_notes,
                    'confirmed_by_membership_id' => $approved->actor_membership_id, 'confirmed_at' => $publishedAt,
                ]);
                $request->update(['status' => 'completed', 'completed_at' => $publishedAt, 'failure_message' => null]);
                $this->audit->current($actor, 'certificate.published', 'certificate_review_event', $event->id,
                    after: ['certificate_revision_id' => $locked->id, 'final_pdf_file_id' => $final->id, 'pdf_sha256' => $final->sha256, 'due_record_id' => $due->id], customerId: $locked->customer_id);
            });
        } catch (Throwable $failure) {
            if (! $failure instanceof ValidationException && ! $failure instanceof AuthorizationException) {
                report($failure);
            }
            $message = $failure instanceof ValidationException
                ? collect($failure->errors())->flatten()->first()
                : 'A publicação não pôde ser concluída. Confira as autorizações, o arquivo e tente novamente.';
            $this->recordFailure($actor, $requestId, $requestKey, $message);
        }
    }

    private function queued(int $id, string $key): ?CertificatePublicationRequest
    {
        return CertificatePublicationRequest::query()->where('request_key', $key)->where('status', 'queued')->lockForUpdate()->find($id);
    }

    private function matchesRequest(User $actor, CertificatePublicationRequest $request, CertificateRevision $revision): void
    {
        Gate::forUser($actor)->authorize('publish', $revision->certificate);
        if ($request->requested_by_membership_id !== $this->context->membership()->id
            || $request->certificate_revision_id !== $revision->id || $request->approved_event_id !== $revision->approved_event_id
            || $request->candidate_file_id !== $revision->candidate_file_id || $revision->status !== 'approved') {
            $this->invalid('A aprovação da solicitação mudou. Confira a versão atual.');
        }
    }

    private function assertPublishable(User $actor, CertificateRevision $revision): CertificateReviewEvent
    {
        Gate::forUser($actor)->authorize('publish', $revision->certificate);
        if ($revision->status !== 'approved' || ! $revision->public_token || ! $revision->verification_url || $revision->template->renderer_key !== PressureGaugeTemplate::NUMBERED_RENDERER) {
            $this->invalid('Prepare a numeração e o QR do certificado e registre a aprovação do novo candidato.');
        }
        $this->readiness->assertReady($revision);
        $number = $revision->certificate->number;
        if (! $number || $number->document_type !== DocumentType::Certificate || $number->state !== DocumentNumberState::Assigned
            || ($number->format_snapshot['certificate_id'] ?? null) !== $revision->certificate_id
            || ($number->format_snapshot['classification'] ?? null) !== $revision->classification) {
            $this->invalid('A numeração vinculada precisa ser conferida.');
        }
        $candidate = $revision->candidate;
        $approved = $revision->approvedEvent;
        $checked = $revision->checkedEvent;
        if (! $candidate || $candidate->purpose !== FilePurpose::CertificateCandidate || $candidate->status !== 'ready' || ! $approved || ! $checked
            || $approved->event_type !== 'approved' || $checked->event_type !== 'checked'
            || $approved->candidate_file_id !== $candidate->id || $checked->candidate_file_id !== $candidate->id
            || ! hash_equals(CertificateContent::hash($revision), $approved->content_hash)
            || ! hash_equals($approved->content_hash, $checked->content_hash)
            || ! hash_equals($candidate->sha256, $approved->pdf_sha256) || ! hash_equals($approved->pdf_sha256, $checked->pdf_sha256)) {
            $this->invalid('A aprovação não corresponde ao conteúdo e ao PDF candidato atuais.');
        }
        $authorization = TechnicalAuthorization::query()->find($approved->technical_authorization_id);
        $item = $revision->certificate->item;
        if (! $authorization || ! $this->authorizations->recordedStillValid($authorization, $item->service, TechnicalClassification::from($revision->classification), $approved->actor)) {
            $this->invalid('A autorização técnica registrada deixou de estar vigente. É necessária nova aprovação.');
        }
        if ($revision->issue_date->toDateString() > now($this->context->tenant()->timezone)->toDateString()) {
            $this->invalid('A data de emissão registrada ainda não ocorreu.');
        }
        if (ExecutionDiscrepancy::query()->where('work_order_id', $item->work_order_id)->where('customer_id', $item->customer_id)
            ->where(fn ($q) => $q->where('execution_item_id', $item->id)->orWhere('scope', 'whole_order'))
            ->whereIn('blocking_status', ['unassessed', 'blocking'])->exists()) {
            $this->invalid('Há divergências deste item ou da OS que precisam de avaliação antes da publicação.');
        }

        return $approved;
    }

    private function recordFailure(User $actor, int $id, string $key, string $message): void
    {
        $this->transaction->run(function () use ($actor, $id, $key, $message) {
            $request = $this->queued($id, $key);
            if (! $request || $request->requested_by_membership_id !== $this->context->membership()->id) {
                return;
            }
            $request->update(['status' => 'failed', 'failure_message' => $message]);
            $this->audit->current($actor, 'certificate.publication_failed', 'certificate_publication_request', $request->id,
                after: ['certificate_revision_id' => $request->certificate_revision_id, 'reason' => $message], customerId: $request->customer_id);
        });
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['publication' => $message]);
    }
}
