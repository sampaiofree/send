<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE certificates
            MODIFY execution_item_id BIGINT UNSIGNED NULL,
            ADD COLUMN origin VARCHAR(16) NOT NULL DEFAULT 'internal',
            ADD COLUMN asset_id BIGINT UNSIGNED NULL,
            ADD UNIQUE KEY cert_origin_uq (tenant_id, customer_id, id, origin),
            ADD CONSTRAINT cert_archive_asset_fk FOREIGN KEY (tenant_id, customer_id, asset_id) REFERENCES assets (tenant_id, customer_id, id),
            ADD CONSTRAINT cert_origin_check CHECK (
                (origin='internal' AND execution_item_id IS NOT NULL AND asset_id IS NULL)
                OR (origin='archive' AND execution_item_id IS NULL AND document_number_id IS NOT NULL AND document_kind='certificate')
            )");

        DB::statement("ALTER TABLE certificate_revisions
            MODIFY execution_item_id BIGINT UNSIGNED NULL,
            MODIFY performed_on DATE NULL,
            ADD COLUMN origin VARCHAR(16) NOT NULL DEFAULT 'internal',
            ADD COLUMN original_revision VARCHAR(32) NULL,
            ADD CONSTRAINT cert_revision_origin_fk FOREIGN KEY (tenant_id, customer_id, certificate_id, origin)
                REFERENCES certificates (tenant_id, customer_id, id, origin),
            DROP CHECK cert_revision_publication_check,
            ADD CONSTRAINT cert_revision_publication_check CHECK (
            (origin='internal' AND execution_item_id IS NOT NULL AND performed_on IS NOT NULL AND original_revision IS NULL AND
            classification IN ('non_accredited','accredited')
            AND ((revision_no=0 AND base_revision_id IS NULL AND change_reason IS NULL) OR (revision_no>0 AND base_revision_id IS NOT NULL AND change_reason IS NOT NULL AND CHAR_LENGTH(TRIM(change_reason))>0))
            AND ((status='superseded' AND superseded_by_revision_id IS NOT NULL) OR (status<>'superseded' AND superseded_by_revision_id IS NULL))
            AND ((generation_mode='native' AND template_version_id IS NOT NULL AND source_pdf_file_id IS NULL AND source_pdf_sha256 IS NULL AND source_identity_hash IS NULL AND import_status IS NULL)
                OR (generation_mode='imported' AND template_version_id IS NULL AND ((source_pdf_file_id IS NULL AND source_pdf_sha256 IS NULL AND source_identity_hash IS NULL AND import_status IS NULL AND status='draft') OR (source_pdf_file_id IS NOT NULL AND source_pdf_sha256 IS NOT NULL AND source_identity_hash IS NOT NULL AND import_status IN ('ready','requires_treatment') AND (status='draft' OR import_status='ready')))))
            AND ((public_token IS NULL AND verification_url IS NULL) OR (public_token IS NOT NULL AND verification_url IS NOT NULL))
            AND (
                (status='draft' AND candidate_file_id IS NULL AND checked_event_id IS NULL AND approved_event_id IS NULL)
                OR (status IN ('awaiting_approval','returned') AND candidate_file_id IS NOT NULL AND approved_event_id IS NULL)
                OR (status IN ('approved','published','superseded','cancelled') AND candidate_file_id IS NOT NULL AND checked_event_id IS NOT NULL AND approved_event_id IS NOT NULL)
            )
            AND ((status IN ('published','superseded','cancelled') AND public_token IS NOT NULL AND final_pdf_file_id IS NOT NULL AND pdf_sha256 IS NOT NULL AND published_at IS NOT NULL AND published_by_membership_id IS NOT NULL)
                OR (status NOT IN ('published','superseded','cancelled') AND final_pdf_file_id IS NULL AND pdf_sha256 IS NULL AND published_at IS NULL AND published_by_membership_id IS NULL))
            ) OR (
                origin='archive' AND generation_mode='archive' AND execution_item_id IS NULL AND performed_on IS NULL
                AND original_revision IS NOT NULL AND issue_date IS NOT NULL AND classification IN ('accredited','non_accredited')
                AND template_version_id IS NULL AND technical_record_id IS NULL AND base_revision_id IS NULL
                AND public_token IS NULL AND verification_url IS NULL AND checked_event_id IS NULL AND approved_event_id IS NULL
                AND candidate_file_id IS NULL AND source_pdf_file_id IS NULL AND next_due_date IS NULL
                AND ((status='archiving' AND final_pdf_file_id IS NULL AND published_at IS NULL)
                    OR (final_pdf_file_id IS NOT NULL AND pdf_sha256 IS NOT NULL AND published_at IS NOT NULL AND published_by_membership_id IS NOT NULL
                        AND ((status='published' AND superseded_by_revision_id IS NULL)
                            OR (status='superseded' AND superseded_by_revision_id IS NOT NULL))))
            )
        )");

        Permission::query()->firstOrCreate(['key' => 'certificates.import_existing']);
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve os originais do acervo importado.');
    }
};
