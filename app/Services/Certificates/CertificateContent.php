<?php

namespace App\Services\Certificates;

use App\Models\CertificateRevision;

final class CertificateContent
{
    public static function snapshot(CertificateRevision $revision): array
    {
        $content = $revision->only([
            'certificate_id', 'execution_item_id', 'customer_id', 'revision_no', 'generation_mode', 'classification',
            'template_version_id', 'technical_record_id', 'issuer_snapshot', 'customer_snapshot', 'asset_snapshot', 'service_snapshot',
            'technical_snapshot', 'due_date_source', 'recurrence_value', 'recurrence_unit', 'due_date_notes',
        ]);
        if ($revision->revision_no > 0) {
            $content += $revision->only(['base_revision_id', 'change_reason']);
        }
        $content['renderer_checksum'] = $revision->template?->renderer_checksum;
        if ($revision->generation_mode === 'imported') {
            $content['import'] = $revision->only(['source_pdf_file_id', 'source_pdf_sha256', 'source_identity_hash', 'import_status']);
        }
        if ($revision->public_token !== null) {
            $content['identification'] = [
                'number_id' => $revision->certificate->number->id,
                'number' => $revision->certificate->number->display_number,
                'token' => $revision->public_token,
                'verification_url' => $revision->verification_url,
            ];
        }
        foreach (['performed_on', 'issue_date', 'next_due_date'] as $date) {
            $content[$date] = $revision->{$date}?->toDateString();
        }

        return self::canonical($content);
    }

    public static function importIdentityHash(CertificateRevision $revision): string
    {
        $content = self::snapshot($revision);
        unset($content['import']);

        return hash('sha256', json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public static function hash(CertificateRevision $revision): string
    {
        return hash('sha256', json_encode(self::snapshot($revision), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private static function canonical(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }

        return array_map(fn ($value) => is_array($value) ? self::canonical($value) : $value, $data);
    }
}
