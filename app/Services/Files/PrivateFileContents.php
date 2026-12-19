<?php

namespace App\Services\Files;

use Illuminate\Support\Facades\Storage;
use Throwable;

/** Integrity check shared by already-authorized internal and portal readers. */
final class PrivateFileContents
{
    public function read(int $tenantId, string $identifier, string $disk, string $key, int $size, string $hash): string
    {
        abort_unless(in_array($disk, ['private', 's3'], true) && $key === "tenants/{$tenantId}/{$identifier}", 404);
        try {
            $bytes = Storage::disk($disk)->get($key);
        } catch (Throwable) {
            abort(409, 'Arquivo indisponível.');
        }
        abort_unless(is_string($bytes) && strlen($bytes) === $size && hash_equals($hash, hash('sha256', $bytes)), 409, 'Arquivo indisponível ou íntegro não confirmado.');

        return $bytes;
    }
}
