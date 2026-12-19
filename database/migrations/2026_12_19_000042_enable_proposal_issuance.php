<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposal_revisions', function (Blueprint $t) {
            $t->foreignId('base_revision_id')->nullable();
            $t->foreignId('formalized_by_membership_id')->nullable();
            $t->char('content_hash', 64)->nullable();
            $t->unsignedTinyInteger('draft_slot')->nullable()->storedAs("CASE WHEN status='draft' THEN 1 ELSE NULL END");
            $t->unique(['tenant_id', 'proposal_id', 'draft_slot'], 'pr_single_draft_uq');
            $t->unique(['tenant_id', 'pdf_file_id'], 'pr_pdf_uq');
            $t->foreign(['tenant_id', 'proposal_id', 'base_revision_id'], 'pr_base_revision_fk')->references(['tenant_id', 'proposal_id', 'id'])->on('proposal_revisions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'formalized_by_membership_id'], 'pr_formalized_by_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE proposals DROP CHECK proposal_draft_check, ADD CONSTRAINT proposal_draft_check CHECK (document_type='proposal' AND archived_at IS NULL AND ((document_number_id IS NULL AND current_revision_id IS NULL) OR (document_number_id IS NOT NULL AND current_revision_id IS NOT NULL)))");
        DB::statement("ALTER TABLE proposal_revisions DROP CHECK pr_draft_check, ADD CONSTRAINT pr_draft_check CHECK (
            model_type IN ('commercial','technical') AND (issue_date IS NULL OR valid_until IS NULL OR valid_until>=issue_date)
            AND ((revision_no=0 AND base_revision_id IS NULL AND change_reason IS NULL)
                OR (revision_no>0 AND base_revision_id IS NOT NULL AND change_reason IS NOT NULL AND CHAR_LENGTH(TRIM(change_reason))>0))
            AND ((status='draft' AND formalized_at IS NULL AND formalized_by_membership_id IS NULL AND pdf_file_id IS NULL AND snapshot IS NULL AND content_hash IS NULL)
                OR (status='awaiting_approval' AND formalized_at IS NOT NULL AND formalized_by_membership_id IS NOT NULL AND pdf_file_id IS NOT NULL AND snapshot IS NOT NULL AND content_hash IS NOT NULL
                    AND issue_date IS NOT NULL AND valid_until IS NOT NULL AND technical_scope IS NOT NULL AND payment_terms IS NOT NULL AND delivery_terms IS NOT NULL)))");
        DB::statement("ALTER TABLE proposal_items DROP CHECK pi_draft_check, ADD CONSTRAINT pi_draft_check CHECK (line_no>0 AND quantity>0 AND CHAR_LENGTH(TRIM(description))>0 AND unit_price>=0 AND discount>=0 AND line_total>=0 AND line_total=ROUND(quantity*unit_price,2)-discount AND (asset_id IS NULL OR (asset_type_id IS NOT NULL AND quantity=1)) AND (asset_type_id IS NULL OR quantity=FLOOR(quantity)) AND planned_mode IN ('field','laboratory'))");
        DB::statement("ALTER TABLE stored_files DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence','demo_pdf','execution_attachment','custody_evidence','certificate_candidate','certificate_final','discrepancy_evidence','proposal_pdf'))");
        DB::statement("ALTER TABLE stored_files ADD CONSTRAINT files_proposal_customer_check CHECK (purpose<>'proposal_pdf' OR (customer_id IS NOT NULL AND mime_type='application/pdf'))");
    }

    public function down(): void
    {
        if (DB::table('proposal_revisions')->where('revision_no', '>', 0)->orWhere('status', '<>', 'draft')->exists()
            || DB::table('document_numbers')->where('document_type', 'proposal')->exists()
            || DB::table('stored_files')->where('purpose', 'proposal_pdf')->exists()) {
            throw new RuntimeException('Preserve a numeração e o histórico das propostas.');
        }
        DB::statement("ALTER TABLE stored_files DROP CHECK files_proposal_customer_check, DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence','demo_pdf','execution_attachment','custody_evidence','certificate_candidate','certificate_final','discrepancy_evidence'))");
        DB::statement("ALTER TABLE proposal_items DROP CHECK pi_draft_check, ADD CONSTRAINT pi_draft_check CHECK (line_no>0 AND quantity>0 AND CHAR_LENGTH(TRIM(description))>0 AND unit_price>=0 AND discount>=0 AND line_total>=0 AND line_total=ROUND(quantity*unit_price,2)-discount AND (asset_id IS NULL OR (asset_type_id IS NOT NULL AND quantity=1)) AND (asset_type_id IS NULL OR quantity=FLOOR(quantity)) AND planned_mode IN ('field','laboratory') AND service_snapshot IS NULL)");
        DB::statement("ALTER TABLE proposal_revisions DROP CHECK pr_draft_check, ADD CONSTRAINT pr_draft_check CHECK (revision_no=0 AND status='draft' AND model_type IN ('commercial','technical') AND formalized_at IS NULL AND pdf_file_id IS NULL AND snapshot IS NULL AND change_reason IS NULL AND (issue_date IS NULL OR valid_until IS NULL OR valid_until>=issue_date))");
        DB::statement("ALTER TABLE proposals DROP CHECK proposal_draft_check, ADD CONSTRAINT proposal_draft_check CHECK (document_type='proposal' AND document_number_id IS NULL AND current_revision_id IS NULL AND archived_at IS NULL)");
        Schema::table('proposal_revisions', function (Blueprint $t) {
            $t->dropForeign('pr_base_revision_fk');
            $t->dropForeign('pr_formalized_by_fk');
            $t->dropUnique('pr_single_draft_uq');
            $t->dropUnique('pr_pdf_uq');
            $t->dropColumn(['base_revision_id', 'formalized_by_membership_id', 'content_hash', 'draft_slot']);
        });
    }
};
