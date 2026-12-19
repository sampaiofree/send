<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_settings', fn (Blueprint $t) => $t->boolean('requires_approved_proposal')->nullable());
        // Use the tenant's own configuration. SEND begins with the approved proposal requirement.
        DB::table('tenant_settings')->whereIn('tenant_id', DB::table('tenants')->where('slug', 'send')->select('id'))->update(['requires_approved_proposal' => true]);

        Schema::create('proposal_decisions', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'customer_id', 'proposal_id', 'proposal_revision_id', 'recorded_by_membership_id'] as $column) {
                $t->foreignId($column);
            }
            $t->foreignId('evidence_file_id')->nullable();
            $t->string('decision', 16);
            $t->dateTime('decided_at', 6);
            $t->string('method', 32);
            $t->string('authorized_by_name');
            $t->string('reference')->nullable();
            $t->text('notes')->nullable();
            $t->char('content_hash', 64);
            $t->char('pdf_sha256', 64);
            $t->dateTime('created_at', 6);
            $t->unique(['tenant_id', 'proposal_revision_id'], 'pd_revision_once_uq');
            $t->unique(['tenant_id', 'customer_id', 'proposal_id', 'proposal_revision_id', 'id'], 'pd_context_uq');
            $t->unique(['tenant_id', 'customer_id', 'id'], 'pd_customer_uq');
            $t->foreign(['tenant_id', 'customer_id', 'proposal_id'], 'pd_proposal_fk')->references(['tenant_id', 'customer_id', 'id'])->on('proposals')->restrictOnDelete();
            $t->foreign(['tenant_id', 'proposal_id', 'proposal_revision_id'], 'pd_revision_fk')->references(['tenant_id', 'proposal_id', 'id'])->on('proposal_revisions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'evidence_file_id'], 'pd_evidence_fk')->references(['tenant_id', 'customer_id', 'id'])->on('stored_files')->restrictOnDelete();
            $t->foreign(['tenant_id', 'recorded_by_membership_id'], 'pd_actor_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE proposal_decisions ADD CONSTRAINT pd_check CHECK (decision IN ('approved','rejected') AND method IN ('email','purchase_order','written','phone','other') AND CHAR_LENGTH(TRIM(authorized_by_name))>0 AND (evidence_file_id IS NOT NULL OR (reference IS NOT NULL AND CHAR_LENGTH(TRIM(reference))>0)))");

        DB::statement("ALTER TABLE proposal_revisions DROP CHECK pr_draft_check, ADD CONSTRAINT pr_draft_check CHECK (
            model_type IN ('commercial','technical') AND (issue_date IS NULL OR valid_until IS NULL OR valid_until>=issue_date)
            AND ((revision_no=0 AND base_revision_id IS NULL AND change_reason IS NULL)
                OR (revision_no>0 AND base_revision_id IS NOT NULL AND change_reason IS NOT NULL AND CHAR_LENGTH(TRIM(change_reason))>0))
            AND ((status='draft' AND formalized_at IS NULL AND formalized_by_membership_id IS NULL AND pdf_file_id IS NULL AND snapshot IS NULL AND content_hash IS NULL)
                OR (status IN ('awaiting_approval','approved','rejected') AND formalized_at IS NOT NULL AND formalized_by_membership_id IS NOT NULL AND pdf_file_id IS NOT NULL AND snapshot IS NOT NULL AND content_hash IS NOT NULL
                    AND issue_date IS NOT NULL AND valid_until IS NOT NULL AND technical_scope IS NOT NULL AND payment_terms IS NOT NULL AND delivery_terms IS NOT NULL)))");

        Schema::table('work_orders', function (Blueprint $t) {
            $t->foreignId('source_proposal_id')->nullable();
            $t->text('customer_request')->nullable();
            $t->unique(['tenant_id', 'source_proposal_id'], 'wo_one_per_proposal_uq');
            $t->unique(['tenant_id', 'customer_id', 'source_proposal_id', 'id'], 'wo_proposal_context_uq');
            $t->foreign(['tenant_id', 'customer_id', 'source_proposal_id'], 'wo_proposal_fk')->references(['tenant_id', 'customer_id', 'id'])->on('proposals')->restrictOnDelete();
            $t->foreign(['tenant_id', 'source_proposal_id', 'source_proposal_revision_id'], 'wo_proposal_revision_fk')->references(['tenant_id', 'proposal_id', 'id'])->on('proposal_revisions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE work_orders DROP CHECK wo_direct, ADD CONSTRAINT wo_direct CHECK (
            CHAR_LENGTH(TRIM(direct_reason))>0 AND document_type='work_order'
            AND ((origin='direct' AND source_proposal_revision_id IS NULL AND (source_proposal_id IS NULL OR operational_status='draft'))
                OR (origin='proposal' AND source_proposal_id IS NOT NULL AND source_proposal_revision_id IS NOT NULL))
            AND ((operational_status='draft' AND opened_at IS NULL AND document_number_id IS NULL AND current_released_revision_id IS NULL)
            OR (operational_status IN ('open','in_progress','completed') AND opened_at IS NOT NULL AND document_number_id IS NOT NULL AND current_released_revision_id IS NOT NULL AND coordinator_membership_id IS NOT NULL))
            AND ((operational_status='completed' AND completed_at IS NOT NULL AND completed_at>=opened_at AND completed_by_membership_id IS NOT NULL AND closure_reason IS NOT NULL AND CHAR_LENGTH(TRIM(closure_reason))>0)
            OR (operational_status<>'completed' AND completed_at IS NULL AND completed_by_membership_id IS NULL AND closure_reason IS NULL)))");

        Schema::table('work_order_revision_items', fn (Blueprint $t) => $t->foreign(['tenant_id', 'customer_id', 'source_proposal_item_id'], 'woi_proposal_item_fk')->references(['tenant_id', 'customer_id', 'id'])->on('proposal_items')->restrictOnDelete());
        DB::statement("ALTER TABLE work_order_revision_items DROP CHECK woi_plan_check, ADD CONSTRAINT woi_plan_check CHECK (line_no>0 AND quantity>0 AND (asset_id IS NULL OR (asset_type_id IS NOT NULL AND quantity=1)) AND (asset_type_id IS NULL OR quantity=FLOOR(quantity)) AND planned_mode IN ('field','laboratory'))");

        Schema::create('work_order_commercial_acceptances', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'customer_id', 'work_order_id', 'proposal_id', 'proposal_revision_id', 'proposal_decision_id'] as $column) {
                $t->foreignId($column);
            }
            $t->boolean('planning_changed');
            $t->char('planning_hash', 64);
            $t->dateTime('created_at', 6);
            $t->unique(['tenant_id', 'proposal_decision_id'], 'woca_decision_uq');
            $t->unique(['tenant_id', 'proposal_revision_id'], 'woca_revision_uq');
            $t->unique(['tenant_id', 'customer_id', 'work_order_id', 'id'], 'woca_order_context_uq');
            $t->foreign(['tenant_id', 'customer_id', 'proposal_id', 'work_order_id'], 'woca_order_fk')->references(['tenant_id', 'customer_id', 'source_proposal_id', 'id'])->on('work_orders')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'proposal_id', 'proposal_revision_id', 'proposal_decision_id'], 'woca_decision_fk')->references(['tenant_id', 'customer_id', 'proposal_id', 'proposal_revision_id', 'id'])->on('proposal_decisions')->restrictOnDelete();
        });
        Schema::create('work_order_commercial_applications', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'customer_id', 'work_order_id', 'acceptance_id', 'work_order_revision_id', 'actor_membership_id'] as $column) {
                $t->foreignId($column);
            }
            $t->dateTime('created_at', 6);
            $t->unique(['tenant_id', 'acceptance_id', 'work_order_revision_id'], 'wocap_once_uq');
            $t->foreign(['tenant_id', 'customer_id', 'work_order_id', 'acceptance_id'], 'wocap_acceptance_fk')->references(['tenant_id', 'customer_id', 'work_order_id', 'id'])->on('work_order_commercial_acceptances')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'work_order_id', 'work_order_revision_id'], 'wocap_revision_fk')->references(['tenant_id', 'customer_id', 'work_order_id', 'id'])->on('work_order_revisions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_membership_id'], 'wocap_actor_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });

        Schema::table('operational_authorizations', function (Blueprint $t) {
            $t->foreignId('commercial_acceptance_id')->nullable();
            $t->foreign(['tenant_id', 'customer_id', 'work_order_id', 'commercial_acceptance_id'], 'oa_commercial_acceptance_fk')->references(['tenant_id', 'customer_id', 'work_order_id', 'id'])->on('work_order_commercial_acceptances')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE operational_authorizations DROP CHECK oa_scope_check, ADD CONSTRAINT oa_scope_check CHECK (work_order_revision_id IS NOT NULL AND reference IS NOT NULL AND ((kind IN ('direct_order','revision_release') AND decision='authorized' AND execution_item_id IS NULL AND discrepancy_id IS NULL AND evidence_file_id IS NULL AND commercial_acceptance_id IS NULL) OR (kind='scope_change' AND decision IN ('authorized','refused','acknowledged') AND discrepancy_id IS NOT NULL AND commercial_acceptance_id IS NULL) OR (kind='final_disposition' AND decision='authorized' AND discrepancy_id IS NULL AND commercial_acceptance_id IS NULL) OR (kind='proposal_acceptance' AND decision='authorized' AND execution_item_id IS NULL AND discrepancy_id IS NULL AND commercial_acceptance_id IS NOT NULL)))");

        DB::statement("ALTER TABLE stored_files DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence','demo_pdf','execution_attachment','custody_evidence','certificate_candidate','certificate_final','discrepancy_evidence','proposal_pdf','proposal_decision_evidence'))");
        DB::statement("ALTER TABLE stored_files ADD CONSTRAINT files_proposal_evidence_check CHECK (purpose<>'proposal_decision_evidence' OR (customer_id IS NOT NULL AND mime_type IN ('application/pdf','image/png','image/jpeg')))");

    }

    public function down(): void
    {
        throw new RuntimeException('Preserve os aceites e vínculos comerciais registrados.');
    }
};
