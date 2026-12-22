<?php

namespace App\Filament\Support;

use App\Enums\FilePurpose;
use App\Models\TenantSetting;
use App\Services\Files\PrivateFileContents;
use App\Services\Tenancy\TenantContext;
use Throwable;

final class CaseSheetHeader
{
    public static function data(): array
    {
        $issuer = app(TenantContext::class)->tenant();
        $settings = TenantSetting::with('logo')->first();

        return [
            'issuer' => $issuer, 'address' => self::address($issuer->address), 'logo' => self::logo($settings),
            'conditions' => $settings?->document_defaults['conditions'] ?? '',
        ];
    }

    public static function address(?array $address): string
    {
        $address = $address ?? [];
        $street = implode(', ', array_filter([$address['street'] ?? null, $address['number'] ?? null, $address['complement'] ?? null, $address['district'] ?? null]));
        $addressLine = implode(' - ', array_filter([$street, $address['city'] ?? null, $address['state'] ?? null]));
        if (filled($address['postal_code'] ?? null)) {
            $addressLine .= ' CEP: '.$address['postal_code'];
        }

        return $addressLine;
    }

    private static function logo(?TenantSetting $settings): ?string
    {
        $file = $settings?->logo;
        if (! $file || $file->purpose !== FilePurpose::CompanyLogo || $file->customer_id !== null || $file->status !== 'ready') {
            return null;
        }
        try {
            $bytes = app(PrivateFileContents::class)->read($file->tenant_id, $file->identifier, $file->disk, $file->storage_key, $file->size_bytes, $file->sha256);
            $image = imagecreatefromstring($bytes);
            imagesavealpha($image, true);
            ob_start();
            try {
                imagepng($image);

                return 'data:image/png;base64,'.base64_encode(ob_get_contents());
            } finally {
                ob_end_clean();
            }
        } catch (Throwable $failure) {
            report($failure);

            return null;
        }
    }
}
