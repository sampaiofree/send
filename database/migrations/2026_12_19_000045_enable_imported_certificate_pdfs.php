<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE stored_files DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence','demo_pdf','execution_attachment','custody_evidence','certificate_candidate','certificate_final','discrepancy_evidence','proposal_pdf','proposal_decision_evidence','certificate_source'))");
        DB::statement("ALTER TABLE stored_files ADD CONSTRAINT files_cert_source_check CHECK (purpose<>'certificate_source' OR (customer_id IS NOT NULL AND mime_type='application/pdf'))");
        DB::statement("ALTER TABLE certificate_revision_files DROP CHECK cert_file_purpose_check, ADD CONSTRAINT cert_file_purpose_check CHECK (purpose IN ('source_pdf','candidate_pdf','final_pdf'))");
        DB::statement("ALTER TABLE certificates DROP CHECK cert_kind_check, ADD CONSTRAINT cert_kind_check CHECK (document_kind IN ('certificate','report'))");
        Schema::table('certificate_revisions', function (Blueprint $table) {
            $table->unsignedBigInteger('template_version_id')->nullable()->change();
            $table->foreignId('source_pdf_file_id')->nullable();
            $table->char('source_pdf_sha256', 64)->nullable();
            $table->char('source_identity_hash', 64)->nullable();
            $table->string('import_status', 32)->nullable();
            $table->foreign(['tenant_id', 'customer_id', 'id', 'source_pdf_file_id'], 'cert_source_link_fk')->references(['tenant_id', 'customer_id', 'certificate_revision_id', 'stored_file_id'])->on('certificate_revision_files')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE certificate_revisions DROP CHECK cert_revision_publication_check, ADD CONSTRAINT cert_revision_publication_check CHECK (
            revision_no=0 AND classification IN ('non_accredited','accredited')
            AND ((generation_mode='native' AND template_version_id IS NOT NULL AND source_pdf_file_id IS NULL AND source_pdf_sha256 IS NULL AND source_identity_hash IS NULL AND import_status IS NULL)
                OR (generation_mode='imported' AND template_version_id IS NULL AND ((source_pdf_file_id IS NULL AND source_pdf_sha256 IS NULL AND source_identity_hash IS NULL AND import_status IS NULL AND status='draft') OR (source_pdf_file_id IS NOT NULL AND source_pdf_sha256 IS NOT NULL AND source_identity_hash IS NOT NULL AND import_status IN ('ready','requires_treatment') AND (status='draft' OR import_status='ready')))))
            AND ((public_token IS NULL AND verification_url IS NULL) OR (public_token IS NOT NULL AND verification_url IS NOT NULL))
            AND (
                (status='draft' AND candidate_file_id IS NULL AND checked_event_id IS NULL AND approved_event_id IS NULL)
                OR (status IN ('awaiting_approval','returned') AND candidate_file_id IS NOT NULL AND approved_event_id IS NULL)
                OR (status IN ('approved','published') AND candidate_file_id IS NOT NULL AND checked_event_id IS NOT NULL AND approved_event_id IS NOT NULL)
            )
            AND ((status='published' AND public_token IS NOT NULL AND final_pdf_file_id IS NOT NULL AND pdf_sha256 IS NOT NULL AND published_at IS NOT NULL AND published_by_membership_id IS NOT NULL)
                OR (status<>'published' AND final_pdf_file_id IS NULL AND pdf_sha256 IS NULL AND published_at IS NULL AND published_by_membership_id IS NULL))
        )");
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve os documentos importados e o histórico de revisão.');
    }
};
