<?php

namespace App\Services\Files;

use App\Enums\FilePurpose;
use App\Models\StoredFile;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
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

        $identifier = (string) Str::uuid();
        $key = "tenants/{$this->context->tenantId()}/{$identifier}";
        $disk = config('filesystems.private_disk');
        throw_unless(in_array($disk, ['private', 's3'], true), RuntimeException::class, 'Disco privado inválido.');
        $storage = Storage::disk($disk);
        $hash = hash('sha256', $bytes);

        try {
            if (! $storage->put($key, $bytes, ['visibility' => 'private']) || hash('sha256', $storage->get($key) ?? '') !== $hash) {
                throw new RuntimeException('Falha na gravação privada.');
            }

            return $this->transaction->run(function () use ($actor, $purpose, $upload, $identifier, $disk, $key, $mime, $bytes, $hash) {
                Gate::forUser($actor)->authorize('upload', [StoredFile::class, $purpose]);
                $file = StoredFile::query()->create([
                    'identifier' => $identifier,
                    'purpose' => $purpose,
                    'disk' => $disk,
                    'storage_key' => $key,
                    'original_name' => Str::limit(basename(str_replace('\\', '/', $upload->getClientOriginalName())), 255, ''),
                    'mime_type' => $mime,
                    'size_bytes' => strlen($bytes),
                    'sha256' => $hash,
                    'status' => 'ready',
                    'uploaded_by_membership_id' => $this->context->membership()->id,
                ]);
                $this->audit->current($actor, 'file.uploaded', 'stored_file', $file->id, after: ['purpose' => $purpose->value, 'size_bytes' => $file->size_bytes]);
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
            try {
                if (! $storage->delete($key)) {
                    report(new RuntimeException('Falha na limpeza de upload privado.'));
                }
            } catch (Throwable) {
                report(new RuntimeException('Falha na limpeza de upload privado.'));
            }
            throw $failure;
        }
    }

    public function read(User $actor, string $identifier): array
    {
        abort_unless(Str::isUuid($identifier), 404);
        $file = StoredFile::query()->where('identifier', $identifier)->firstOrFail();
        Gate::forUser($actor)->authorize('download', $file);
        abort_unless(in_array($file->disk, ['private', 's3'], true) && $file->storage_key === $file->expectedKey(), 404);
        try {
            $bytes = Storage::disk($file->disk)->get($file->storage_key);
        } catch (Throwable) {
            abort(409, 'Arquivo indisponível.');
        }
        abort_unless(is_string($bytes) && strlen($bytes) === $file->size_bytes && hash_equals($file->sha256, hash('sha256', $bytes)), 409, 'Arquivo indisponível ou íntegro não confirmado.');
        Gate::forUser($actor)->authorize('download', $file);
        $this->audit->current($actor, 'file.downloaded', 'stored_file', $file->id);

        return [$file, $bytes];
    }
}
