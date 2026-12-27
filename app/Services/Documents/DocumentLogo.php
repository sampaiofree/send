<?php

namespace App\Services\Documents;

use App\Enums\FilePurpose;
use App\Models\StoredFile;
use App\Services\Files\PrivateFileContents;
use App\Services\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class DocumentLogo
{
    public static function reference(?StoredFile $logo): ?array
    {
        if ($logo && ($logo->purpose !== FilePurpose::CompanyLogo || $logo->status !== 'ready' || $logo->customer_id !== null)) {
            throw ValidationException::withMessages(['pdf' => 'Confira o logotipo da empresa nas configurações.']);
        }

        return $logo?->only('id', 'sha256');
    }

    public static function png(array $issuer): ?string
    {
        throw_unless($issuer['id'] === app(TenantContext::class)->tenantId(), InvalidArgumentException::class);
        $logo = null;
        if ($reference = $issuer['logo'] ?? null) {
            $file = StoredFile::query()->where('purpose', FilePurpose::CompanyLogo)->whereNull('customer_id')->where('status', 'ready')->findOrFail($reference['id']);
            throw_unless(hash_equals($reference['sha256'], $file->sha256), InvalidArgumentException::class);
            $bytes = app(PrivateFileContents::class)->read($file->tenant_id, $file->identifier, $file->disk, $file->storage_key, $file->size_bytes, $file->sha256);
            $image = @imagecreatefromstring($bytes);
            throw_unless($image !== false, InvalidArgumentException::class);
            imagesavealpha($image, true);
            ob_start();
            imagepng($image);
            $logo = base64_encode(ob_get_clean());
            unset($image);
        }

        return $logo;
    }
}
