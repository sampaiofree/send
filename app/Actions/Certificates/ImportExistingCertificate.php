<?php

namespace App\Actions\Certificates;

use App\Actions\Portal\SendCertificate;
use App\Enums\IssuanceScope;
use App\Models\ArchiveQrReservation;
use App\Models\Asset;
use App\Models\Certificate;
use App\Models\CertificateRevision;
use App\Models\Customer;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Files\PrivateFiles;
use App\Services\Numbering\DocumentNumberAllocator;
use App\Services\Numbering\NumberFormat;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final readonly class ImportExistingCertificate
{
    public function __construct(
        private PrivateFiles $files,
        private DocumentNumberAllocator $numbers,
        private ActivityRecorder $audit,
        private SendCertificate $delivery,
        private TenantContext $context,
        private AuthorizationTransaction $transaction,
    ) {}

    public function execute(User $actor, array $data): CertificateRevision
    {
        Gate::forUser($actor)->authorize('importExisting', Certificate::class);
        Validator::make($data, [
            'customer_id' => 'required|integer|min:1',
            'customer_location_id' => 'nullable|integer|min:1',
            'pdf' => 'required|file|max:10240',
            'number' => ['required', 'string', 'max:160', 'not_regex:/[\p{C}<>]/u'],
            'revision' => ['required', 'regex:/^[0-9]{1,32}$/D'],
            'issue_date' => 'required|date_format:Y-m-d|after_or_equal:1000-01-01|before_or_equal:today',
            'next_due_date' => 'nullable|date_format:Y-m-d|after_or_equal:1000-01-01',
            'classification' => 'required|in:accredited,non_accredited',
            'asset_id' => 'nullable|integer|min:1',
            'sequence_id' => 'nullable|integer|min:1',
            'expected_revision_id' => 'nullable|integer|min:1',
            'qr_reservation_id' => 'sometimes|required|integer|min:1',
        ])->validate();
        if (! mb_check_encoding($data['number'], 'UTF-8') || mb_strlen(NumberFormat::normalize($data['number'])) > 160) {
            throw ValidationException::withMessages(['number' => 'Confira o número original.']);
        }
        if ((int) $data['revision'] > 4294967295) {
            throw ValidationException::withMessages(['revision' => 'Confira a revisão original.']);
        }
        $upload = $data['pdf'];
        $this->files->storeArchive($actor, (int) $data['customer_id'], mb_substr($upload->getClientOriginalName(), 0, 255), $upload->get(),
            function (StoredFile $file) use ($actor, $data, &$revision) {
                $revision = $this->record($actor, $file, $data);
            });

        return $revision;
    }

    private function record(User $actor, StoredFile $file, array $data): CertificateRevision
    {
        $customer = Customer::query()->findOrFail($file->customer_id);
        $asset = isset($data['asset_id']) ? $this->asset($customer->id, (int) $data['asset_id']) : null;
        $member = $this->context->membership()->id;
        $reservation = null;
        if (isset($data['qr_reservation_id'])) {
            $reservation = ArchiveQrReservation::query()->whereKey($data['qr_reservation_id'])
                ->where('membership_id', $member)->whereNull('certificate_revision_id')
                ->where('created_at', '>', now()->subHours(ArchiveQrReservation::HOURS))->lockForUpdate()->first();
            if (! $reservation) {
                throw ValidationException::withMessages(['qr_reservation_id' => 'Reserva indisponível ou expirada. Reabra a importação e substitua o QR Code no documento antes de assinar.']);
            }
        }
        $certificate = Certificate::query()->where('document_kind', 'certificate')
            ->whereHas('number', fn ($q) => $q->where('normalized_number', NumberFormat::normalize($data['number'])))
            ->lockForUpdate()->first();
        $current = $certificate?->publishedRevision;
        $locationId = isset($data['customer_location_id']) ? (int) $data['customer_location_id'] : null;
        $location = $current?->customer_snapshot['location'] ?? null;
        $revisionNo = (int) $data['revision'];
        if ($certificate) {
            if ($certificate->origin !== 'archive' || $certificate->customer_id !== $customer->id || $current?->status !== 'published') {
                throw ValidationException::withMessages(['number' => 'Este número não está disponível para importação.']);
            }
            if ($certificate->revisions()->where('revision_no', $revisionNo)->exists()) {
                throw ValidationException::withMessages(['revision' => 'Esta revisão já foi importada.']);
            }
            if ($asset && $asset->id !== $certificate->asset_id) {
                throw ValidationException::withMessages(['asset_id' => 'Confira o vínculo de equipamento no certificado existente.']);
            }
            if ($locationId !== null && $locationId !== $certificate->customer_location_id) {
                throw ValidationException::withMessages(['number' => 'As revisões mantêm a unidade do certificado existente. Confira o número original.']);
            }
            if (! in_array($certificate->number->sequence->issuance_scope?->value, [null, IssuanceScope::Shared->value, $data['classification']], true)) {
                throw ValidationException::withMessages(['classification' => 'Confira a classificação do certificado existente.']);
            }
        }
        if ((int) ($data['expected_revision_id'] ?? 0) !== (int) $current?->id) {
            throw ValidationException::withMessages(['revision' => 'Confira a revisão vigente antes de continuar.']);
        }
        if (! $certificate) {
            if ($locationId !== null) {
                $location = $customer->locations()->where('active', true)->lockForUpdate()->find($locationId)?->only(['id', 'name', 'type_name'])
                    ?? throw ValidationException::withMessages(['customer_location_id' => 'Selecione uma unidade ativa do cliente informado.']);
            }
            $number = $this->numbers->recordArchive($actor, $data);
            $certificate = new Certificate;
            $certificate->forceFill(['origin' => 'archive', 'customer_id' => $customer->id, 'asset_id' => $asset?->id,
                'customer_location_id' => $locationId,
                'document_kind' => 'certificate', 'document_number_id' => $number->id, 'created_by_membership_id' => $member])->saveOrFail();
        }

        $history = $current && $revisionNo < $current->revision_no;
        $snapshot = ['number' => $certificate->number->display_number, 'revision' => (string) $data['revision'],
            'customer_location_id' => $certificate->customer_location_id,
            'archive_next_due_date' => filled($data['next_due_date'] ?? null) ? $data['next_due_date'] : null,
            'classification' => $data['classification'], 'issue_date' => $data['issue_date'], 'customer_id' => $customer->id, 'sha256' => $file->sha256];
        $revision = new CertificateRevision;
        $revision->forceFill([
            'certificate_id' => $certificate->id, 'customer_id' => $customer->id, 'origin' => 'archive', 'generation_mode' => 'archive',
            'revision_no' => $revisionNo, 'original_revision' => (string) $data['revision'], 'classification' => $data['classification'],
            'issue_date' => $data['issue_date'], 'archive_next_due_date' => $snapshot['archive_next_due_date'],
            'status' => 'archiving', 'created_by_membership_id' => $member,
            'issuer_snapshot' => $this->context->tenant()->only('legal_name'),
            'customer_snapshot' => $customer->only(['legal_name', 'trade_name']) + ['location' => $location],
            'asset_snapshot' => $certificate->asset?->only(['tag', 'serial_number']) ?? [],
            'service_snapshot' => [], 'technical_snapshot' => [], 'content_hash' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)),
        ])->saveOrFail();
        $revision->files()->create(['customer_id' => $customer->id, 'stored_file_id' => $file->id, 'purpose' => 'final_pdf']);

        // The file link references the revision. Complete both sides before moving the published pointer.
        if ($current && ! $history) {
            throw_unless(CertificateRevision::query()->whereKey($current->id)->transition('published', 'superseded', ['superseded_by_revision_id' => $revision->id]) === 1, RuntimeException::class);
        }
        throw_unless(CertificateRevision::query()->whereKey($revision->id)->where('status', 'archiving')->toBase()->update([
            'status' => $history ? 'superseded' : 'published', 'superseded_by_revision_id' => $history ? $current->id : null,
            'final_pdf_file_id' => $file->id, 'pdf_sha256' => $file->sha256, 'published_by_membership_id' => $member,
            'published_at' => now('UTC')->format('Y-m-d H:i:s.u'),
        ]) === 1, RuntimeException::class);
        if (! $history) {
            throw_unless(Certificate::query()->whereKey($certificate->id)->markPublished($revision->id, $current?->id) === 1, RuntimeException::class);
        }
        $revision->refresh();
        if ($reservation) {
            $reservation->customer_id = $customer->id;
            $reservation->certificate_revision_id = $revision->id;
            $reservation->saveOrFail();
        }
        if (! $current) {
            $this->delivery->initialImport($actor, $revision, $data);
        }
        $this->audit->current($actor, 'certificate.archive_imported', 'certificate_revision', $revision->id,
            after: $snapshot + ['origin' => 'archive', 'status' => $revision->status, 'previous_current_id' => $current?->id, 'asset_id' => $certificate->asset_id, 'qr_reservation_id' => $reservation?->id], customerId: $customer->id);

        return $revision;
    }

    public function linkAsset(User $actor, Certificate $certificate, int $assetId): void
    {
        $this->transaction->run(function () use ($actor, $certificate, $assetId) {
            Gate::forUser($actor)->authorize('importExisting', Certificate::class);
            $record = Certificate::query()->where('origin', 'archive')->whereNull('asset_id')->lockForUpdate()->findOrFail($certificate->id);
            $this->asset($record->customer_id, $assetId);
            Certificate::query()->whereKey($record->id)->toBase()->update(['asset_id' => $assetId, 'updated_at' => now('UTC')]);
            $this->audit->current($actor, 'certificate.archive_asset_linked', 'certificate', $record->id, after: ['asset_id' => $assetId], customerId: $record->customer_id);
        });
    }

    private function asset(int $customerId, int $id): Asset
    {
        return Asset::query()->where('customer_id', $customerId)->lockForUpdate()->find($id)
            ?? throw ValidationException::withMessages(['asset_id' => 'Selecione um equipamento do cliente informado.']);
    }
}
