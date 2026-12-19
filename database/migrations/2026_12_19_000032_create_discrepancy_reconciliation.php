<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('execution_discrepancies', function (Blueprint $t) {
            $t->unique(['tenant_id', 'customer_id', 'work_order_id', 'id'], 'difference_context_uq');
            $t->unique(['tenant_id', 'customer_id', 'work_order_id', 'reference_revision_id', 'id'], 'difference_revision_uq');
        });
        Schema::table('operational_authorizations', function (Blueprint $t) {
            $t->unique(['tenant_id', 'customer_id', 'work_order_id', 'discrepancy_id', 'id'], 'oa_difference_uq');
            $t->foreign(['tenant_id', 'customer_id', 'work_order_id', 'discrepancy_id'], 'oa_difference_fk')->references(['tenant_id', 'customer_id', 'work_order_id', 'id'])->on('execution_discrepancies')->restrictOnDelete();
            $t->foreign(['tenant_id', 'work_order_id', 'execution_item_id'], 'oa_execution_fk')->references(['tenant_id', 'work_order_id', 'id'])->on('service_execution_items')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE operational_authorizations DROP CHECK oa_direct, ADD CONSTRAINT oa_scope_check CHECK (
            work_order_revision_id IS NOT NULL AND reference IS NOT NULL AND (
                (kind='direct_order' AND decision='authorized' AND execution_item_id IS NULL AND discrepancy_id IS NULL AND evidence_file_id IS NULL)
                OR (kind='scope_change' AND decision IN ('authorized','refused','acknowledged') AND discrepancy_id IS NOT NULL)))");

        Schema::create('discrepancy_affected_items', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'customer_id', 'work_order_id', 'discrepancy_id', 'execution_item_id'] as $column) {
                $t->foreignId($column);
            }
            $t->unique(['tenant_id', 'discrepancy_id', 'execution_item_id'], 'difference_affected_uq');
            $t->index(['tenant_id', 'execution_item_id'], 'difference_affected_item_idx');
            $t->foreign(['tenant_id', 'customer_id', 'work_order_id', 'discrepancy_id'], 'affected_difference_fk')->references(['tenant_id', 'customer_id', 'work_order_id', 'id'])->on('execution_discrepancies')->restrictOnDelete();
            $t->foreign(['tenant_id', 'work_order_id', 'execution_item_id'], 'affected_execution_fk')->references(['tenant_id', 'work_order_id', 'id'])->on('service_execution_items')->restrictOnDelete();
        });
        Schema::create('discrepancy_events', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'customer_id', 'work_order_id', 'reference_revision_id', 'discrepancy_id', 'actor_membership_id'] as $column) {
                $t->foreignId($column);
            }
            foreach (['authorization_id', 'evidence_file_id', 'matched_planned_item_id', 'reconciled_revision_id'] as $column) {
                $t->foreignId($column)->nullable();
            }
            $t->string('event_type', 32);
            $t->string('impact', 32);
            $t->string('scope', 16);
            $t->string('blocking_status', 32);
            $t->string('disposition', 32)->nullable();
            $t->boolean('requires_revision')->default(false);
            $t->text('reason');
            $t->json('affected_items_snapshot');
            $t->dateTime('created_at', 6);
            $t->unique(['tenant_id', 'discrepancy_id', 'id'], 'difference_event_uq');
            $t->foreign(['tenant_id', 'customer_id', 'work_order_id', 'reference_revision_id', 'discrepancy_id'], 'event_difference_fk')->references(['tenant_id', 'customer_id', 'work_order_id', 'reference_revision_id', 'id'])->on('execution_discrepancies')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_membership_id'], 'event_reconciler_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'work_order_id', 'discrepancy_id', 'authorization_id'], 'event_authorization_fk')->references(['tenant_id', 'customer_id', 'work_order_id', 'discrepancy_id', 'id'])->on('operational_authorizations')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'evidence_file_id'], 'event_evidence_fk')->references(['tenant_id', 'customer_id', 'id'])->on('stored_files')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'reference_revision_id', 'matched_planned_item_id'], 'event_matched_plan_fk')->references(['tenant_id', 'customer_id', 'work_order_revision_id', 'id'])->on('work_order_revision_items')->restrictOnDelete();
            $t->foreign(['tenant_id', 'work_order_id', 'reconciled_revision_id'], 'event_revised_order_fk')->references(['tenant_id', 'work_order_id', 'id'])->on('work_order_revisions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE discrepancy_events ADD CONSTRAINT difference_event_check CHECK (
            CHAR_LENGTH(TRIM(reason))>0 AND impact IN ('commercial','technical','both') AND scope IN ('items','whole_order') AND reconciled_revision_id IS NULL AND (
                (event_type IN ('assessment','reopened') AND blocking_status='blocking' AND disposition IS NULL AND matched_planned_item_id IS NULL)
                OR (event_type='resolution' AND requires_revision=0 AND ((disposition='accepted_without_revision' AND blocking_status='non_blocking' AND authorization_id IS NOT NULL) OR (disposition='not_publish' AND blocking_status='blocking' AND matched_planned_item_id IS NULL)))))");
        Schema::table('execution_discrepancies', function (Blueprint $t) {
            $t->foreign(['tenant_id', 'id', 'current_resolution_id'], 'difference_resolution_fk')->references(['tenant_id', 'discrepancy_id', 'id'])->on('discrepancy_events')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE execution_discrepancies DROP CHECK discrepancy_initial_check, ADD CONSTRAINT discrepancy_state_check CHECK (
            scope IN ('items','whole_order') AND ((status='pending' AND impact='unclassified' AND blocking_status='unassessed' AND current_resolution_id IS NULL AND scope='items')
            OR (status='in_review' AND impact IN ('commercial','technical','both') AND blocking_status='blocking' AND current_resolution_id IS NULL)
            OR (status='resolved' AND impact IN ('commercial','technical','both') AND blocking_status IN ('blocking','non_blocking') AND current_resolution_id IS NOT NULL)))");
        DB::statement("ALTER TABLE stored_files DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence','demo_pdf','execution_attachment','custody_evidence','certificate_candidate','certificate_final','discrepancy_evidence'))");
        DB::statement("ALTER TABLE stored_files ADD CONSTRAINT files_difference_customer_check CHECK (purpose<>'discrepancy_evidence' OR customer_id IS NOT NULL)");
    }

    public function down(): void
    {
        // Decisions and their evidence are historical facts and cannot be discarded by rollback.
        throw_if(DB::table('discrepancy_events')->exists(), RuntimeException::class, 'Reconciliation history must be preserved.');
        DB::statement("ALTER TABLE stored_files DROP CHECK files_difference_customer_check, DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence','demo_pdf','execution_attachment','custody_evidence','certificate_candidate','certificate_final'))");
        DB::statement("ALTER TABLE execution_discrepancies DROP CHECK discrepancy_state_check, ADD CONSTRAINT discrepancy_initial_check CHECK (current_resolution_id IS NULL AND scope='items' AND impact='unclassified' AND blocking_status='unassessed' AND status='pending')");
        Schema::table('execution_discrepancies', fn (Blueprint $t) => $t->dropForeign('difference_resolution_fk'));
        Schema::drop('discrepancy_events');
        Schema::drop('discrepancy_affected_items');
        DB::statement("ALTER TABLE operational_authorizations DROP CHECK oa_scope_check, ADD CONSTRAINT oa_direct CHECK (execution_item_id IS NULL AND discrepancy_id IS NULL AND evidence_file_id IS NULL AND kind='direct_order' AND decision='authorized' AND work_order_revision_id IS NOT NULL AND reference IS NOT NULL)");
        Schema::table('operational_authorizations', function (Blueprint $t) {
            $t->dropForeign('oa_difference_fk');
            $t->dropForeign('oa_execution_fk');
            $t->dropUnique('oa_difference_uq');
        });
        Schema::table('execution_discrepancies', function (Blueprint $t) {
            $t->dropUnique('difference_context_uq');
            $t->dropUnique('difference_revision_uq');
        });
    }
};
