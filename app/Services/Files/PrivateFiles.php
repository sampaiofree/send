<?php

namespace App\Services\Files;

use App\Enums\FilePurpose;
use App\Models\StoredFile;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Documents\PdfValidator;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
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

    public function findDemoPdf(User $actor, string $requestId, string $requestHash): ?StoredFile
    {
        $file = $this->lookupDemoPdf($actor, $requestId, $requestHash);
        if ($file !== null) {
            $this->verifiedBytes($actor, $file);
        }

        return $file;
    }

    public function storeDemoPdf(User $actor, string $requestId, string $requestHash, string $bytes): StoredFile
    {
        Gate::forUser($actor)->authorize('generateDemoPdf', StoredFile::class);
        throw_unless(Str::isUuid($requestId) && preg_match('/^[a-f0-9]{64}$/D', $requestHash), \InvalidArgumentException::class);
        if ($existing = $this->findDemoPdf($actor, $requestId, $requestHash)) {
            return $existing;
        }

        app(PdfValidator::class)->inspect($bytes);

        return $this->persist($actor, FilePurpose::DemoPdf, 'demonstracao.pdf', 'application/pdf', $bytes, $requestId, $requestHash);
    }

    private function persist(User $actor, FilePurpose $purpose, string $name, string $mime, string $bytes, ?string $requestId = null, ?string $requestHash = null): StoredFile
    {
        $identifier = (string) Str::uuid();
        $key = "tenants/{$this->context->tenantId()}/{$identifier}";
        $disk = config('filesystems.private_disk');
        throw_unless(in_array($disk, ['private', 's3'], true), RuntimeException::class, 'Disco privado inválido.');
        $storage = Storage::disk($disk);
        $hash = hash('sha256', $bytes);
        try {
            // Write under a fresh random key outside the database transaction.
            // A concurrent retry can only discard its own unreferenced object.
            if (! $storage->put($key, $bytes, ['visibility' => 'private']) || hash('sha256', $storage->get($key) ?? '') !== $hash) {
                throw new RuntimeException('Falha na gravação privada.');
            }

            $file = $this->transaction->run(function () use ($actor, $purpose, $name, $identifier, $disk, $key, $mime, $bytes, $hash, $requestId, $requestHash) {
                if ($purpose === FilePurpose::DemoPdf) {
                    if ($existing = $this->lookupDemoPdf($actor, $requestId, $requestHash)) {
                        return $existing;
                    }
                } else {
                    Gate::forUser($actor)->authorize('upload', [StoredFile::class, $purpose]);
                }

                $file = StoredFile::query()->create([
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
                    'document_request_id' => $requestId,
                    'document_request_hash' => $requestHash,
                ]);
                $this->audit->current($actor, $purpose === FilePurpose::DemoPdf ? 'file.generated' : 'file.uploaded', 'stored_file', $file->id, after: ['purpose' => $purpose->value, 'size_bytes' => $file->size_bytes]);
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

    private function lookupDemoPdf(User $actor, string $requestId, string $requestHash): ?StoredFile
    {
        Gate::forUser($actor)->authorize('generateDemoPdf', StoredFile::class);
        $file = StoredFile::query()->where('document_request_id', $requestId)->first();
        if ($file !== null) {
            abort_unless($file->purpose === FilePurpose::DemoPdf && hash_equals($file->document_request_hash, $requestHash), 409);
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
        abort_unless(in_array($file->disk, ['private', 's3'], true) && $file->storage_key === $file->expectedKey(), 404);
        try {
            $bytes = Storage::disk($file->disk)->get($file->storage_key);
        } catch (Throwable) {
            abort(409, 'Arquivo indisponível.');
        }
        abort_unless(is_string($bytes) && strlen($bytes) === $file->size_bytes && hash_equals($file->sha256, hash('sha256', $bytes)), 409, 'Arquivo indisponível ou íntegro não confirmado.');
        Gate::forUser($actor)->authorize('download', $file);

        return $bytes;
    }
}
