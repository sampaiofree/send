<?php

namespace App\Filament\Support;

use App\Enums\FilePurpose;
use App\Models\StoredFile;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Services\Files\PrivateFileContents;
use App\Services\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class CompanyLogoPreview
{
    // Supply three device pixels per CSS pixel in the 112 × 44 top bar slot.
    private const NAVIGATION_WIDTH = 336;

    private const NAVIGATION_HEIGHT = 132;

    public static function forNavigation(Tenant $tenant): ?string
    {
        if (Filament::getCurrentPanel()?->getId() !== 'app' || ! $tenant->is(Filament::getTenant())
            || $tenant->getKey() !== app(TenantContext::class)->tenantId()) {
            return null;
        }

        // The sidebar and top bar share one lookup per request.
        $attributes = request()->attributes;
        $key = self::class.'.'.$tenant->getKey();
        if (! $attributes->has($key)) {
            $file = TenantSetting::with('logo')->first()?->logo;
            $attributes->set($key, $file ? self::image($file, compact: true) : null);
        }

        return $attributes->get($key);
    }

    public static function image(StoredFile $file, bool $compact = false): ?string
    {
        if ($file->tenant_id !== app(TenantContext::class)->tenantId() || $file->purpose !== FilePurpose::CompanyLogo
            || $file->customer_id !== null || $file->status !== 'ready') {
            return null;
        }

        try {
            if ($compact) {
                $size = self::NAVIGATION_WIDTH.'x'.self::NAVIGATION_HEIGHT;

                return Cache::remember("tenants:{$file->tenant_id}:logo:{$size}:{$file->identifier}:{$file->sha256}", 3600,
                    fn () => self::render($file, self::NAVIGATION_WIDTH, self::NAVIGATION_HEIGHT));
            }

            return self::render($file, 360, 200);
        } catch (Throwable $failure) {
            report($failure);

            return null;
        }
    }

    private static function render(StoredFile $file, int $width, int $height): string
    {
        $bytes = app(PrivateFileContents::class)->read($file->tenant_id, $file->identifier, $file->disk, $file->storage_key, $file->size_bytes, $file->sha256);
        $image = imagecreatefromstring($bytes);
        $scale = min(1, $width / imagesx($image), $height / imagesy($image));
        if ($scale < 1) {
            $targetWidth = max(1, (int) round(imagesx($image) * $scale));
            $targetHeight = max(1, (int) round(imagesy($image) * $scale));
            $preview = imagecreatetruecolor($targetWidth, $targetHeight);
            imagealphablending($preview, false);
            imagecopyresampled($preview, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, imagesx($image), imagesy($image));
            $image = $preview;
        }
        imagesavealpha($image, true);
        ob_start();
        try {
            imagepng($image);

            return 'data:image/png;base64,'.base64_encode(ob_get_contents());
        } finally {
            ob_end_clean();
        }
    }
}
