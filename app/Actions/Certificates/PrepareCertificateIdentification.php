<?php

namespace App\Actions\Certificates;

use App\Models\Certificate;
use App\Models\CertificateRevision;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Certificates\CertificateContent;
use App\Services\Certificates\CertificateReviewReadiness;
use App\Services\Certificates\PressureGaugeTemplate;
use App\Services\Documents\QrCode;
use App\Services\Numbering\DocumentNumberAllocator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class PrepareCertificateIdentification
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private DocumentNumberAllocator $allocator,
        private CertificateReviewReadiness $readiness,
        private QrCode $qr,
        private ActivityRecorder $audit,
    ) {}

    public function execute(User $actor, Certificate $record, string $fingerprint): CertificateRevision
    {
        return $this->transaction->run(function () use ($actor, $record, $fingerprint) {
            $certificate = Certificate::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('submit', $certificate);
            $revision = $certificate->workingRevision()->with('template')->lockForUpdate()->firstOrFail();
            if ($revision->status !== 'draft' || ! hash_equals($revision->workflowFingerprint(), $fingerprint)) {
                throw ValidationException::withMessages(['review' => 'A situação ou o conteúdo mudou. Reabra o certificado.']);
            }
            $this->readiness->assertReady($revision, forIdentification: true);
            $number = $this->allocator->assignToCertificate($actor, $certificate);
            if ($revision->public_token) {
                return $revision;
            }

            $template = $revision->generation_mode === 'native' ? PressureGaugeTemplate::numberedVersion(PressureGaugeTemplate::forRendering($revision->template)) : null;
            if ($template) {
                PressureGaugeTemplate::assertRenderer($template);
            }
            $token = (string) Str::uuid();
            $url = $this->qr->certificateUrl($token);
            $revision->setRelation('certificate', $certificate->refresh()->setRelation('number', $number));
            $revision->setRelation('template', $template);
            $revision->forceFill(['template_version_id' => $template?->id, 'public_token' => $token, 'verification_url' => $url]);
            $hash = CertificateContent::hash($revision);
            throw_unless(CertificateRevision::query()->whereKey($revision->id)->prepareIdentification($template?->id, $token, $url, $hash) === 1,
                ValidationException::withMessages(['review' => 'A identificação do certificado mudou. Reabra o rascunho.']));
            $this->audit->current($actor, 'certificate.identification_prepared', 'certificate_revision', $revision->id,
                after: ['document_number_id' => $number->id, 'template_version_id' => $template?->id, 'content_hash' => $hash], customerId: $revision->customer_id);

            return $certificate->workingRevision()->with('template')->firstOrFail();
        });
    }
}
