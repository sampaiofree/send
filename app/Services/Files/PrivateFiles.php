<?php

namespace App\Services\Files;

use App\Actions\Executions\RecordExecutionItem;
use App\Actions\WorkOrders\GenerateOrderPdf;
use App\Enums\FilePurpose;
use App\Models\Certificate;
use App\Models\CertificateRevision;
use App\Models\CustodyReceipt;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\ProposalRevision;
use App\Models\ServiceExecutionItem;
use App\Models\StoredFile;
use App\Models\TenantSetting;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderDocument;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Documents\PdfValidator;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class PrivateFiles
{
    public function __construct(
        private TenantContext $context,
        private AuthorizationTransaction $transaction,
        private ActivityRecorder $audit,
    ) {}

    public function upload(User $actor, FilePurpose $purpose, UploadedFile $upload): StoredFile
    {
        Gate::forUser($actor)->authorize('upload', [StoredFile::class, $purpose]);
        $limit = $purpose === FilePurpose::CompanyLogo ? 2 * 1024 * 1024 : 10 * 1024 * 1024;
        $mime = $upload->isValid() ? $upload->getMimeType() : null;
        $extension = strtolower($upload->getClientOriginalExtension());
        $validExtension = match ($mime) {
            'image/png' => $extension === 'png',
            'image/jpeg' => in_array($extension, ['jpg', 'jpeg'], true),
            default => false,
        };
        if (! $upload->isValid() || ! $validExtension || $upload->getSize() > $limit || $upload->getSize() === 0) {
            throw ValidationException::withMessages(['file' => 'Envie uma imagem PNG ou JPEG dentro do limite permitido.']);
        }
        $bytes = $upload->get();
        $dimensions = @getimagesizefromstring($bytes);
        if (strlen($bytes) > $limit || ! $dimensions || $dimensions['mime'] !== $mime || $dimensions[0] * $dimensions[1] > 16000000 || ! @imagecreatefromstring($bytes)) {
            throw ValidationException::withMessages(['file' => 'Imagem inválida ou dimensões excessivas.']);
        }

        $name = Str::limit(basename(str_replace('\\', '/', $upload->getClientOriginalName())), 255, '');

        return $this->persist($actor, $purpose, $name, $mime, $bytes);
    }

    public function uploadExecution(User $actor, ServiceExecutionItem $item, UploadedFile $upload, ?string $description = null, ?string $fingerprint = null): StoredFile
    {
        Gate::forUser($actor)->authorize('record', $item);
        $fingerprint ??= app(RecordExecutionItem::class)->fingerprint($item);
        if (! $upload->isValid() || $upload->getSize() === 0 || $upload->getSize() > 10 * 1024 * 1024) {
            throw ValidationException::withMessages(['file' => 'Envie um arquivo válido de até 10 MB.']);
        }
        $extension = strtolower($upload->getClientOriginalExtension());
        $mime = $upload->getMimeType();
        $bytes = $upload->get();
        $purpose = 'evidence';
        if (in_array($extension, ['png', 'jpg', 'jpeg'], true)) {
            $expected = $extension === 'png' ? 'image/png' : 'image/jpeg';
            $dimensions = @getimagesizefromstring($bytes);
            if ($mime !== $expected || ! $dimensions || $dimensions['mime'] !== $expected || $dimensions[0] * $dimensions[1] > 16000000 || ! @imagecreatefromstring($bytes)) {
                throw ValidationException::withMessages(['file' => 'Imagem inválida ou dimensões excessivas.']);
            }
            $purpose = 'photo';
        } elseif (in_array($extension, ['xlsx', 'xlsm'], true)) {
            $zip = new \ZipArchive;
            if ($zip->open($upload->getRealPath(), \ZipArchive::RDONLY) !== true) {
                throw ValidationException::withMessages(['file' => 'Planilha inválida.']);
            }
            try {
                $types = $zip->statName('[Content_Types].xml');
                $workbook = $zip->statName('xl/workbook.xml');
                $content = $types && $types['size'] < 1000000 ? $zip->getFromName('[Content_Types].xml') : false;
                $expected = $extension === 'xlsm' ? 'application/vnd.ms-excel.sheet.macroEnabled.main+xml' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml';
                if (! $workbook || ! is_string($content) || ! str_contains($content, $expected)) {
                    throw ValidationException::withMessages(['file' => 'O conteúdo da planilha não corresponde ao formato informado.']);
                }
            } finally {
                $zip->close();
            }
            $mime = $extension === 'xlsm' ? 'application/vnd.ms-excel.sheet.macroEnabled.12' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
            $purpose = 'worksheet';
        } elseif ($extension !== 'pdf' || $mime !== 'application/pdf' || ! str_starts_with($bytes, '%PDF-')) {
            throw ValidationException::withMessages(['file' => 'Envie uma foto PNG/JPEG, planilha XLSX/XLSM ou PDF.']);
        }
        if ($description !== null && mb_strlen($description) > 10000) {
            throw ValidationException::withMessages(['description' => 'Descrição muito extensa.']);
        }

        return $this->persist($actor, FilePurpose::ExecutionAttachment, Str::limit(basename(str_replace('\\', '/', $upload->getClientOriginalName())), 255, ''), $mime, $bytes, item: $item, attachmentPurpose: $purpose, description: $description, fingerprint: $fingerprint);
    }

    /** Write private evidence and append the corresponding physical events in the same commit. */
    public function recordCustodyEvidence(User $actor, WorkOrder|CustomerRequest $order, UploadedFile $upload, Closure $record): Collection
    {
        $events = collect();
        $this->recordOperationalEvidence($actor, $order, FilePurpose::CustodyEvidence, $upload, function (StoredFile $file) use ($record, &$events) {
            $events = $record($file);
        });

        return $events;
    }

    public function recordDiscrepancyEvidence(User $actor, WorkOrder $order, UploadedFile $upload, Closure $record): void
    {
        $this->recordOperationalEvidence($actor, $order, FilePurpose::DiscrepancyEvidence, $upload, $record);
    }

    private function recordOperationalEvidence(User $actor, WorkOrder|CustomerRequest $order, FilePurpose $purpose, UploadedFile $upload, Closure $record): void
    {
        Gate::forUser($actor)->authorize($purpose === FilePurpose::CustodyEvidence ? 'recordCustody' : 'reconcile', $order);
        [$name, $mime, $bytes] = $this->validatedEvidence($upload);
        $this->persist($actor, $purpose, $name, $mime, $bytes, evidenceContext: $order, recordEvidence: $record);
    }

    public function attachRequestFile(User $actor, CustomerRequest $request, UploadedFile $upload): StoredFile
    {
        Gate::forUser($actor)->authorize('update', $request);
        [$name, $mime, $bytes] = $this->validatedEvidence($upload);

        return $this->persist($actor, FilePurpose::CustomerRequestAttachment, $name, $mime, $bytes, customerRequest: $request);
    }

    public function recordProposalDecisionEvidence(User $actor, ProposalRevision $revision, UploadedFile $upload, Closure $record): StoredFile
    {
        Gate::forUser($actor)->authorize('recordDecision', $revision->proposal);
        [$name, $mime, $bytes] = $this->validatedEvidence($upload);

        return $this->persist($actor, FilePurpose::ProposalDecisionEvidence, $name, $mime, $bytes, proposalRevision: $revision, recordProposal: $record);
    }

    private function validatedEvidence(UploadedFile $upload): array
    {
        if (! $upload->isValid() || $upload->getSize() === 0 || $upload->getSize() > 10 * 1024 * 1024) {
            throw ValidationException::withMessages(['evidence' => 'Envie um arquivo válido de até 10 MB.']);
        }
        $extension = strtolower($upload->getClientOriginalExtension());
        $mime = $upload->getMimeType();
        $bytes = $upload->get();
        if (in_array($extension, ['png', 'jpg', 'jpeg'], true)) {
            $expected = $extension === 'png' ? 'image/png' : 'image/jpeg';
            $dimensions = @getimagesizefromstring($bytes);
            if ($mime !== $expected || ! $dimensions || $dimensions['mime'] !== $expected || $dimensions[0] * $dimensions[1] > 16000000 || ! @imagecreatefromstring($bytes)) {
                throw ValidationException::withMessages(['evidence' => 'Imagem inválida ou dimensões excessivas.']);
            }
        } elseif ($extension !== 'pdf' || $mime !== 'application/pdf' || ! str_starts_with($bytes, '%PDF-')) {
            throw ValidationException::withMessages(['evidence' => 'Envie uma foto PNG ou JPEG, ou um PDF.']);
        }

        return [Str::limit(basename(str_replace('\\', '/', $upload->getClientOriginalName())), 255, ''), $mime, $bytes];
    }

    public function storeArchive(User $actor, int $customerId, string $name, string $bytes, Closure $record): StoredFile
    {
        Gate::forUser($actor)->authorize('importExisting', Certificate::class);
        app(PdfValidator::class)->inspectArchive($bytes);

        return $this->persist($actor, FilePurpose::CertificateFinal, $name, 'application/pdf', $bytes,
            recordEvidence: $record, archiveCustomerId: $customerId);
    }

    public function storeCertificateSource(User $actor, CertificateRevision $revision, string $name, string $bytes, Closure $record): StoredFile
    {
        Gate::forUser($actor)->authorize('submit', $revision->certificate);
        app(PdfValidator::class)->inspect($bytes);

        return $this->persist($actor, FilePurpose::CertificateSource, $name, 'application/pdf', $bytes, candidateRevision: $revision, recordCandidate: $record);
    }

    /** Persist the generated candidate and its revision event in a single database commit. */
    public function storeCertificateCandidate(User $actor, CertificateRevision $revision, string $bytes, Closure $record): StoredFile
    {
        Gate::forUser($actor)->authorize('submit', $revision->certificate);
        app(PdfValidator::class)->inspect($bytes);

        return $this->persist($actor, FilePurpose::CertificateCandidate, 'certificado-candidato.pdf', 'application/pdf', $bytes, candidateRevision: $revision, recordCandidate: $record);
    }

    /** Copy the approved bytes exactly. The final link and publication commit together. */
    public function storeCertificateFinal(User $actor, CertificateRevision $revision, string $bytes, Closure $record): StoredFile
    {
        Gate::forUser($actor)->authorize('publish', $revision->certificate);
        app(PdfValidator::class)->inspect($bytes);

        return $this->persist($actor, FilePurpose::CertificateFinal, 'certificado-publicado.pdf', 'application/pdf', $bytes, candidateRevision: $revision, recordCandidate: $record);
    }

    public function storeProposalPdf(User $actor, ProposalRevision $revision, string $bytes, Closure $record): StoredFile
    {
        Gate::forUser($actor)->authorize('issue', $revision->proposal);
        app(PdfValidator::class)->inspect($bytes);

        return $this->persist($actor, FilePurpose::ProposalPdf, 'proposta-revisao-'.$revision->displayNumber().'.pdf', 'application/pdf', $bytes, proposalRevision: $revision, recordProposal: $record);
    }

    public function storeOrderPdf(User $actor, WorkOrderDocument $document, string $bytes): StoredFile
    {
        app(PdfValidator::class)->inspect($bytes);

        return $this->persist($actor, FilePurpose::WorkOrderPdf, 'os-revisao-'.$document->revision->displayNumber().'.pdf', 'application/pdf', $bytes, orderDocument: $document);
    }

    public function storeCustodyReceipt(User $actor, CustodyReceipt $receipt, CarbonImmutable $issuedAt, string $bytes): StoredFile
    {
        Gate::forUser($actor)->authorize('issueCustodyReceipt', $receipt->serviceCase);
        app(PdfValidator::class)->inspect($bytes);

        return $this->persist($actor, FilePurpose::CustodyReceiptPdf, 'recibo-de-entrega.pdf', 'application/pdf', $bytes,
            custodyReceipt: $receipt, receiptIssuedAt: $issuedAt);
    }

    private function persist(User $actor, FilePurpose $purpose, string $name, string $mime, string $bytes, ?ServiceExecutionItem $item = null, ?string $attachmentPurpose = null, ?string $description = null, WorkOrder|CustomerRequest|null $evidenceContext = null, ?Closure $recordEvidence = null, ?CertificateRevision $candidateRevision = null, ?Closure $recordCandidate = null, ?ProposalRevision $proposalRevision = null, ?Closure $recordProposal = null, ?CustomerRequest $customerRequest = null, ?WorkOrderDocument $orderDocument = null, ?string $fingerprint = null, ?CustodyReceipt $custodyReceipt = null, ?CarbonImmutable $receiptIssuedAt = null, ?int $archiveCustomerId = null): StoredFile
    {
        $identifier = (string) Str::uuid();
        $key = "tenants/{$this->context->tenantId()}/{$identifier}";
        $disk = config('filesystems.private_disk');
        $storage = PrivateStorage::disk($disk, $this->context->tenantId());
        $hash = hash('sha256', $bytes);
        try {
            // Write under a fresh random key outside the database transaction.
            // A concurrent retry can only discard its own unreferenced object.
            if (! $storage->put($key, $bytes, ['visibility' => 'private']) || hash('sha256', $storage->get($key) ?? '') !== $hash) {
                throw new RuntimeException('Falha na gravação privada.');
            }

            $file = $this->transaction->run(function () use ($actor, $purpose, $name, $identifier, $disk, $key, $mime, $bytes, $hash, $item, $attachmentPurpose, $description, $evidenceContext, $recordEvidence, $candidateRevision, $recordCandidate, $proposalRevision, $recordProposal, $customerRequest, $orderDocument, $fingerprint, $custodyReceipt, $receiptIssuedAt, $archiveCustomerId) {
                if ($archiveCustomerId !== null) {
                    Gate::forUser($actor)->authorize('importExisting', Certificate::class);
                    if (! Customer::query()->whereKey($archiveCustomerId)->lockForUpdate()->first()) {
                        throw ValidationException::withMessages(['customer_id' => 'Selecione um cliente desta empresa.']);
                    }
                    if (StoredFile::query()->where('sha256', $hash)->where('customer_id', '<>', $archiveCustomerId)
                        ->whereIn('purpose', [FilePurpose::CertificateFinal, FilePurpose::CertificateSource, FilePurpose::CertificateCandidate])->exists()) {
                        throw ValidationException::withMessages(['pdf' => 'Confira o cliente e o PDF selecionado. Este arquivo já está cadastrado.']);
                    }
                } elseif ($custodyReceipt) {
                    $custodyReceipt = CustodyReceipt::query()->lockForUpdate()->findOrFail($custodyReceipt->id);
                    Gate::forUser($actor)->authorize('issueCustodyReceipt', $custodyReceipt->serviceCase);
                    if ($custodyReceipt->stored_file_id) {
                        return $custodyReceipt->file;
                    }
                } elseif ($orderDocument) {
                    $orderDocument = WorkOrderDocument::query()->lockForUpdate()->findOrFail($orderDocument->id);
                    GenerateOrderPdf::check($actor, $orderDocument);
                    if ($orderDocument->stored_file_id) {
                        return $orderDocument->file;
                    }
                } elseif ($item) {
                    $item = ServiceExecutionItem::query()->lockForUpdate()->findOrFail($item->id);
                    Gate::forUser($actor)->authorize('record', $item);
                    if (! hash_equals(app(RecordExecutionItem::class)->fingerprint($item), $fingerprint)) {
                        throw ValidationException::withMessages(['file' => 'O responsável mudou. Atualize a ficha para consultar a versão atual.']);
                    }
                    $existing = $item->attachments()->where('description', $description)->whereHas('file', fn ($q) => $q->where('sha256', $hash)->where('original_name', $name))->with('file')->first();
                    if ($existing) {
                        return $existing->file;
                    }
                } elseif ($customerRequest) {
                    $customerRequest = CustomerRequest::query()->lockForUpdate()->findOrFail($customerRequest->id);
                    Gate::forUser($actor)->authorize('update', $customerRequest);
                    if ($existing = $customerRequest->files()->where('sha256', $hash)->where('original_name', $name)->first()) {
                        return $existing;
                    }
                } elseif ($evidenceContext) {
                    $evidenceContext = $evidenceContext::query()->lockForUpdate()->findOrFail($evidenceContext->id);
                    Gate::forUser($actor)->authorize($purpose === FilePurpose::CustodyEvidence ? 'recordCustody' : 'reconcile', $evidenceContext);
                } elseif ($candidateRevision) {
                    $candidateRevision = CertificateRevision::query()->with('certificate')->lockForUpdate()->findOrFail($candidateRevision->id);
                    Gate::forUser($actor)->authorize($purpose === FilePurpose::CertificateFinal ? 'publish' : 'submit', $candidateRevision->certificate);
                } elseif ($proposalRevision) {
                    $proposal = Proposal::query()->lockForUpdate()->findOrFail($proposalRevision->proposal_id);
                    Gate::forUser($actor)->authorize($purpose === FilePurpose::ProposalDecisionEvidence ? 'recordDecision' : 'issue', $proposal);
                    $proposalRevision = $proposal->revisions()->lockForUpdate()->findOrFail($proposalRevision->id);
                    $proposalRevision->setRelation('proposal', $proposal);
                } else {
                    Gate::forUser($actor)->authorize('upload', [StoredFile::class, $purpose]);
                }

                $file = StoredFile::query()->create([
                    'customer_id' => $archiveCustomerId ?? $custodyReceipt?->customer_id ?? $orderDocument?->customer_id ?? $item?->customer_id ?? $evidenceContext?->customer_id ?? $candidateRevision?->customer_id ?? $proposalRevision?->customer_id ?? $customerRequest?->customer_id,
                    'identifier' => $identifier,
                    'purpose' => $purpose,
                    'disk' => $disk,
                    'storage_key' => $key,
                    'original_name' => $name,
                    'mime_type' => $mime,
                    'size_bytes' => strlen($bytes),
                    'sha256' => $hash,
                    'status' => 'ready',
                    'uploaded_by_membership_id' => $this->context->membership()->id,
                ]);
                $this->audit->current($actor, $archiveCustomerId === null && in_array($purpose, [FilePurpose::CertificateCandidate, FilePurpose::CertificateFinal, FilePurpose::ProposalPdf, FilePurpose::WorkOrderPdf, FilePurpose::CustodyReceiptPdf], true) ? 'file.generated' : 'file.uploaded', 'stored_file', $file->id, after: ['purpose' => $purpose->value, 'size_bytes' => $file->size_bytes]);
                if ($item) {
                    $attachment = $item->attachments()->create([
                        'customer_id' => $item->customer_id, 'service_execution_id' => $item->service_execution_id,
                        'stored_file_id' => $file->id, 'purpose' => $attachmentPurpose, 'description' => $description,
                        'created_by_membership_id' => $this->context->membership()->id,
                    ]);
                    $this->audit->current($actor, 'execution_attachment.recorded', 'execution_attachment', $attachment->id,
                        after: ['execution_item_id' => $item->id, 'stored_file_id' => $file->id], customerId: $item->customer_id);
                }
                if ($customerRequest) {
                    $customerRequest->files()->attach($file->id, $customerRequest->only('tenant_id', 'customer_id'));
                    $customerRequest->version++;
                    $customerRequest->save();
                    $this->audit->current($actor, 'customer_request.attached', 'customer_request', $customerRequest->id, after: ['stored_file_id' => $file->id], customerId: $customerRequest->customer_id);
                }
                if ($orderDocument) {
                    $orderDocument->stored_file_id = $file->id;
                    $orderDocument->save();
                }
                if ($custodyReceipt) {
                    $custodyReceipt->stored_file_id = $file->id;
                    $custodyReceipt->issued_at = $receiptIssuedAt;
                    $custodyReceipt->save();
                    $this->audit->current($actor, 'custody_receipt.issued', 'custody_receipt', $custodyReceipt->id,
                        after: ['service_case_id' => $custodyReceipt->service_case_id, 'stored_file_id' => $file->id], customerId: $custodyReceipt->customer_id);
                }
                if ($recordEvidence) {
                    $recordEvidence($file);
                }
                if ($recordCandidate) {
                    $recordCandidate($candidateRevision, $file);
                }
                if ($recordProposal) {
                    $recordProposal($proposalRevision, $file);
                }
                if ($purpose === FilePurpose::CompanyLogo) {
                    $settings = TenantSetting::query()->firstOrNew([]);
                    $previous = $settings->logo_file_id;
                    $settings->logo_file_id = $file->id;
                    $settings->save();
                    $this->audit->current($actor, 'company.logo_updated', 'tenant_settings', $settings->id, ['logo_file_id' => $previous], ['logo_file_id' => $file->id]);
                }

                return $file;
            });
        } catch (Throwable $failure) {
            $this->discardUnreferenced($storage, $key);
            throw $failure;
        }

        if ($file->identifier !== $identifier) {
            $this->discardUnreferenced($storage, $key);
            $this->verifiedBytes($actor, $file);
        }

        return $file;
    }

    private function discardUnreferenced(object $storage, string $key): void
    {
        try {
            // A lost commit acknowledgement can leave a referenced object.
            // When the database cannot confirm absence, keep the object private.
            if (StoredFile::query()->where('storage_key', $key)->exists()) {
                return;
            }
            if (! $storage->delete($key)) {
                report(new RuntimeException('Falha na limpeza de upload privado.'));
            }
        } catch (Throwable) {
            report(new RuntimeException('Falha na limpeza de upload privado.'));
        }
    }

    public function read(User $actor, string $identifier): array
    {
        abort_unless(Str::isUuid($identifier), 404);
        $file = StoredFile::query()->where('identifier', $identifier)->firstOrFail();
        $bytes = $this->verifiedBytes($actor, $file);
        $this->audit->current($actor, 'file.downloaded', 'stored_file', $file->id);

        return [$file, $bytes];
    }

    private function verifiedBytes(User $actor, StoredFile $file): string
    {
        Gate::forUser($actor)->authorize('download', $file);
        $bytes = app(PrivateFileContents::class)->read($file->tenant_id, $file->identifier, $file->disk, $file->storage_key, $file->size_bytes, $file->sha256);
        Gate::forUser($actor)->authorize('download', $file);

        return $bytes;
    }
}
