<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificate_revisions', function (Blueprint $table) {
            $table->foreignId('base_revision_id')->nullable();
            $table->text('change_reason')->nullable();
            $table->foreignId('superseded_by_revision_id')->nullable();
            $table->unsignedBigInteger('working_certificate_id')->nullable()->storedAs("CASE WHEN status IN ('draft','awaiting_approval','returned','approved') THEN certificate_id ELSE NULL END");
            $table->unique(['tenant_id', 'working_certificate_id'], 'cert_single_working_uq');
            $table->foreign(['tenant_id', 'customer_id', 'certificate_id', 'base_revision_id'], 'cert_base_revision_fk')->references(['tenant_id', 'customer_id', 'certificate_id', 'id'])->on('certificate_revisions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id', 'certificate_id', 'superseded_by_revision_id'], 'cert_superseded_by_fk')->references(['tenant_id', 'customer_id', 'certificate_id', 'id'])->on('certificate_revisions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE certificate_revisions DROP CHECK cert_revision_publication_check, ADD CONSTRAINT cert_revision_publication_check CHECK (
            classification IN ('non_accredited','accredited')
            AND ((revision_no=0 AND base_revision_id IS NULL AND change_reason IS NULL) OR (revision_no>0 AND base_revision_id IS NOT NULL AND change_reason IS NOT NULL AND CHAR_LENGTH(TRIM(change_reason))>0))
            AND ((status='superseded' AND superseded_by_revision_id IS NOT NULL) OR (status<>'superseded' AND superseded_by_revision_id IS NULL))
            AND ((generation_mode='native' AND template_version_id IS NOT NULL AND source_pdf_file_id IS NULL AND source_pdf_sha256 IS NULL AND source_identity_hash IS NULL AND import_status IS NULL)
                OR (generation_mode='imported' AND template_version_id IS NULL AND ((source_pdf_file_id IS NULL AND source_pdf_sha256 IS NULL AND source_identity_hash IS NULL AND import_status IS NULL AND status='draft') OR (source_pdf_file_id IS NOT NULL AND source_pdf_sha256 IS NOT NULL AND source_identity_hash IS NOT NULL AND import_status IN ('ready','requires_treatment') AND (status='draft' OR import_status='ready')))))
            AND ((public_token IS NULL AND verification_url IS NULL) OR (public_token IS NOT NULL AND verification_url IS NOT NULL))
            AND (
                (status='draft' AND candidate_file_id IS NULL AND checked_event_id IS NULL AND approved_event_id IS NULL)
                OR (status IN ('awaiting_approval','returned') AND candidate_file_id IS NOT NULL AND approved_event_id IS NULL)
                OR (status IN ('approved','published','superseded') AND candidate_file_id IS NOT NULL AND checked_event_id IS NOT NULL AND approved_event_id IS NOT NULL)
            )
            AND ((status IN ('published','superseded') AND public_token IS NOT NULL AND final_pdf_file_id IS NOT NULL AND pdf_sha256 IS NOT NULL AND published_at IS NOT NULL AND published_by_membership_id IS NOT NULL)
                OR (status NOT IN ('published','superseded') AND final_pdf_file_id IS NULL AND pdf_sha256 IS NULL AND published_at IS NULL AND published_by_membership_id IS NULL))
        )");
        DB::statement("ALTER TABLE certificate_review_events DROP CHECK cert_review_event_check, ADD CONSTRAINT cert_review_event_check CHECK (
            event_type IN ('submitted','checked','returned','approved','approval_invalidated','published','superseded')
            AND ((event_type='approved' AND technical_authorization_id IS NOT NULL AND authorization_snapshot IS NOT NULL) OR (event_type<>'approved' AND technical_authorization_id IS NULL AND authorization_snapshot IS NULL))
            AND ((event_type='submitted' AND content_snapshot IS NOT NULL) OR (event_type<>'submitted' AND content_snapshot IS NULL))
            AND (event_type NOT IN ('returned','approval_invalidated','superseded') OR (reason IS NOT NULL AND CHAR_LENGTH(TRIM(reason))>0))
        )");
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve o histórico de revisões documentais.');
    }
};
