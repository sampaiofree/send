<?php

namespace App\Actions\Certificates;

use App\Enums\DocumentNumberState;
use App\Enums\DocumentType;
use App\Models\Certificate;
use App\Models\CertificateRevision;
use App\Models\ServiceExecutionItem;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Certificates\CertificateContent;
use App\Services\Documents\CalibrationLabelSheet;
use App\Services\Documents\PdfRenderer;
use App\Services\Documents\QrCode;
use App\Services\Interventions\OccurrenceChronology;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class PrintCalibrationLabel
{
    public function __construct(
        private TenantContext $context,
        private AuthorizationTransaction $transaction,
        private ActivityRecorder $audit,
        private QrCode $qr,
        private PdfRenderer $renderer,
    ) {}

    public function preview(User $actor, Certificate $certificate, int $revisionId): array
    {
        $revision = $this->currentRevision($actor, $certificate, $revisionId);
        $sheet = CalibrationLabelSheet::proof($revision, $this->qr->encode($revision->verification_url));

        return $sheet + ['fingerprint' => hash('sha256', $revision->id.'|'.$sheet['html'])];
    }

    public function execute(User $actor, Certificate $certificate, int $revisionId, string $fingerprint): string
    {
        $sheet = $this->preview($actor, $certificate, $revisionId);
        if (! hash_equals($sheet['fingerprint'], $fingerprint)) {
            $this->invalid('A etiqueta mudou. Abra a prévia novamente e confira os dados antes de imprimir.');
        }

        $bytes = $this->renderer->renderCalibrationLabel($sheet);
        // Rendering can take several seconds. Recheck authorization, publication and chronology
        // before releasing the file, without holding a database lock while Chrome is running.
        $this->transaction->run(function () use ($actor, $certificate, $revisionId, $sheet) {
            $revision = $this->currentRevision($actor, $certificate, $revisionId, lock: true);
            $this->audit->current($actor, 'certificate.label_generated', 'certificate_revision', $revision->id,
                after: [
                    'layout' => CalibrationLabelSheet::TEMPLATE, 'proof' => true, 'revision_no' => $revision->revision_no,
                    'width_mm' => $sheet['width_mm'], 'height_mm' => $sheet['height_mm'],
                ], customerId: $revision->customer_id);
        });

        return $bytes;
    }

    private function currentRevision(User $actor, Certificate $certificate, int $revisionId, bool $lock = false): CertificateRevision
    {
        $record = Certificate::query()->with(['number', 'publishedRevision.template'])
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($certificate->id);
        Gate::forUser($actor)->authorize('printLabel', $record);
        $revision = $record->publishedRevision;
        if ($revision->id !== $revisionId) {
            $this->invalid('A revisão vigente mudou. Atualize a lista e confira a nova etiqueta.');
        }

        $revision->setRelation('certificate', $record);
        if ($record->number?->state !== DocumentNumberState::Assigned || $record->number->document_type !== DocumentType::Certificate
            || blank($record->number->display_number) || ! $revision->performed_on
            || $revision->execution_item_id !== $record->execution_item_id
            || ($revision->issuer_snapshot['id'] ?? null) !== $record->tenant_id
            || ($revision->customer_snapshot['id'] ?? null) !== $record->customer_id
            || ! hash_equals($revision->content_hash, CertificateContent::hash($revision))) {
            $this->invalid('Não foi possível confirmar a identificação da revisão. Confira os dados publicados.');
        }

        // A later change of the verification domain must not rewrite an existing QR.
        $url = $revision->verification_url;
        if (! Str::isUuid($revision->public_token, 4) || ! filter_var($url, FILTER_VALIDATE_URL)
            || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)
            || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_QUERY) !== null
            || parse_url($url, PHP_URL_FRAGMENT) !== null || ! str_ends_with($url, '/certificate-verification/'.$revision->public_token)) {
            $this->invalid('O endereço do QR Code não corresponde à revisão publicada. Confira a identificação do certificado.');
        }

        $this->checkOccurrence($revision);

        return $revision;
    }

    private function checkOccurrence(CertificateRevision $revision): void
    {
        $assetId = $revision->asset_snapshot['id'] ?? null;
        $serviceId = $revision->service_snapshot['id'] ?? null;
        if (! $assetId || ! $serviceId) {
            $this->invalid('Confira o equipamento e o serviço vinculados à revisão publicada.');
        }

        $items = ServiceExecutionItem::query()->where('customer_id', $revision->customer_id)
            ->where('asset_id', $assetId)->where('service_id', $serviceId)
            ->where(fn ($query) => $query->whereNotNull('performed_on')->orWhereNotNull('started_at'))
            ->get(['id', 'asset_id', 'status', 'classification', 'requires_document', 'performed_on', 'started_at', 'ended_at']);
        [, , $latest] = OccurrenceChronology::latest($items, $this->context->tenant()->timezone);
        if (! $latest || $latest->id !== $revision->execution_item_id || $latest->classification !== $revision->classification
            || $latest->performed_on?->toDateString() !== $revision->performed_on->toDateString()) {
            $this->invalid('Há outra ocorrência ou a ordem das calibrações é incerta. Confira a calibração atual do equipamento.');
        }

        $due = $latest->load('dueRecords.revision.certificate')->confirmedDueRecord();
        if (! $due || $due->certificate_revision_id !== $revision->id || $due->customer_id !== $revision->customer_id
            || $due->asset_id !== $assetId || $due->service_id !== $serviceId
            || $due->next_due_date?->toDateString() !== $revision->next_due_date?->toDateString()) {
            $this->invalid('Não foi possível confirmar o prazo desta calibração. Confira o histórico do equipamento.');
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['label' => $message]);
    }
}
