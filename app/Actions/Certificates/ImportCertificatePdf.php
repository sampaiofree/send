<?php

namespace App\Actions\Certificates;

use App\Models\Certificate;
use App\Models\CertificateRevision;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Certificates\CertificateContent;
use App\Services\Documents\PdfValidator;
use App\Services\Files\PrivateFiles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class ImportCertificatePdf
{
    public function __construct(private PrivateFiles $files, private PdfValidator $pdf, private ActivityRecorder $audit) {}

    public function execute(User $actor, Certificate $record, string $fingerprint, UploadedFile $upload, bool $identityConfirmed): CertificateRevision
    {
        Gate::forUser($actor)->authorize('submit', $record);
        $revision = $record->draft()->firstOrFail();
        $this->assertDraft($revision, $fingerprint);
        if (! $upload->isValid() || $upload->getSize() > 10 * 1024 * 1024) {
            throw ValidationException::withMessages(['pdf' => 'Selecione um PDF válido de até 10 MB.']);
        }
        $bytes = $upload->get();
        $this->pdf->inspect($bytes);
        $status = 'requires_treatment';
        if ($identityConfirmed) {
            try {
                $this->pdf->inspect($bytes, forImport: true);
                $status = 'ready';
            } catch (ValidationException) {
                // Keep the original private. Signed or incompatible PDFs require the
                // laboratory's homologated treatment before being made publishable.
            }
        }
        $identityHash = CertificateContent::importIdentityHash($revision);
        $sha256 = hash('sha256', $bytes);
        if ($revision->source_pdf_sha256 === $sha256 && $revision->source_identity_hash === $identityHash && $revision->import_status === $status) {
            return $revision;
        }

        $name = mb_substr($upload->getClientOriginalName(), 0, 255);
        $this->files->storeCertificateSource($actor, $revision, $name, $bytes, function (CertificateRevision $locked, StoredFile $file) use ($actor, $fingerprint, $identityHash, $status) {
            $this->assertDraft($locked, $fingerprint);
            $locked->files()->create(['customer_id' => $locked->customer_id, 'stored_file_id' => $file->id, 'purpose' => 'source_pdf']);
            $locked->forceFill(['source_pdf_file_id' => $file->id, 'source_pdf_sha256' => $file->sha256, 'source_identity_hash' => $identityHash, 'import_status' => $status]);
            $hash = CertificateContent::hash($locked);
            throw_unless(CertificateRevision::query()->whereKey($locked->id)->attachSource($file->id, $file->sha256, $status, $identityHash, $hash) === 1, AuthorizationException::class);
            $this->audit->current($actor, 'certificate.source_imported', 'certificate_revision', $locked->id, after: [
                'source_pdf_file_id' => $file->id, 'source_pdf_sha256' => $file->sha256, 'import_status' => $status, 'content_hash' => $hash,
            ], customerId: $locked->customer_id);
        });

        return CertificateRevision::query()->findOrFail($revision->id);
    }

    private function assertDraft(CertificateRevision $revision, string $fingerprint): void
    {
        if ($revision->status !== 'draft' || $revision->generation_mode !== 'imported' || ! $revision->public_token || ! hash_equals($revision->workflowFingerprint(), $fingerprint)) {
            throw ValidationException::withMessages(['pdf' => 'Prepare a identidade e o QR e confira a revisão atual antes de importar o PDF.']);
        }
    }
}
