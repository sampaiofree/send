<?php

namespace App\Services\Documents;

use App\Enums\SpecificationType;
use App\Models\CertificateRevision;
use App\Services\Certificates\PressureGaugeTemplate;
use App\Services\Tenancy\TenantContext;
use InvalidArgumentException;

final readonly class CertificateSheet
{
    private function __construct(public string $html, public ?string $printHeader) {}

    public static function fromDraft(CertificateRevision $revision): self
    {
        throw_unless($revision->tenant_id === app(TenantContext::class)->tenantId() && $revision->hasHtmlPreview(), InvalidArgumentException::class);
        $template = PressureGaugeTemplate::forRendering($revision->template);
        $revision = self::forDisplay($revision);
        if (in_array($template->renderer_key, [PressureGaugeTemplate::REFERENCE_RENDERER_V4, PressureGaugeTemplate::REFERENCE_RENDERER_V5], true)) {
            $numbered = PressureGaugeTemplate::isNumbered($template);
            throw_unless($numbered ? $revision->public_token && $revision->verification_url && $revision->certificate->number : ! $revision->public_token, InvalidArgumentException::class);

            return new self(view($template->renderer_key, [
                'revision' => $revision,
                'logo' => DocumentLogo::png($revision->issuer_snapshot),
                'qr' => $numbered ? base64_encode(app(QrCode::class)->encode($revision->verification_url)) : null,
            ])->render(), null);
        }

        if (PressureGaugeTemplate::isNumbered($revision->template)) {
            throw_unless($revision->public_token && $revision->verification_url && $revision->certificate->number, InvalidArgumentException::class);

            return new self(view($revision->template->renderer_key, [
                'revision' => $revision, 'qr' => base64_encode(app(QrCode::class)->encode($revision->verification_url)),
            ])->render(), in_array($revision->template->renderer_key, [PressureGaugeTemplate::REFERENCE_RENDERER_V2, PressureGaugeTemplate::REFERENCE_RENDERER_V3], true)
                ? 'SEM VALIDADE TÉCNICA'
                : 'DEMONSTRAÇÃO • SEM VALIDADE TÉCNICA');
        }

        return new self(view($revision->template->renderer_key, ['revision' => $revision])->render(), 'RASCUNHO • SEM VALIDADE TÉCNICA');
    }

    /** Versioned templates append the unit to a scalar. Keep the original snapshot intact. */
    private static function forDisplay(CertificateRevision $revision): CertificateRevision
    {
        $asset = $revision->asset_snapshot;
        foreach ($asset['specification_fields'] ?? [] as $field) {
            $key = $field['key'];
            if ($field['type'] === SpecificationType::Range->value && isset($asset['specifications'][$key])) {
                $asset['specifications'][$key] = SpecificationType::formatRange($asset['specifications'][$key]);
            }
        }
        if ($asset !== $revision->asset_snapshot) {
            $revision = clone $revision;
            $revision->asset_snapshot = $asset;
        }

        return $revision;
    }
}
