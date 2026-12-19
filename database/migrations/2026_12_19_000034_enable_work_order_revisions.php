<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_order_revisions', function (Blueprint $t) {
            $t->foreignId('base_revision_id')->nullable();
            $t->foreignId('coordinator_membership_id')->nullable();
            $t->uuid('registration_key')->nullable();
            $t->json('preview_snapshot')->nullable();
            $t->foreignId('abandoned_by_membership_id')->nullable();
            $t->dateTime('abandoned_at', 6)->nullable();
            $t->text('abandon_reason')->nullable();
            $t->unsignedTinyInteger('draft_slot')->nullable()->storedAs("CASE WHEN status='draft' THEN 1 ELSE NULL END");
            $t->unsignedTinyInteger('released_slot')->nullable()->storedAs("CASE WHEN status='released' THEN 1 ELSE NULL END");
            $t->unique(['tenant_id', 'work_order_id', 'draft_slot'], 'wor_single_draft_uq');
            $t->unique(['tenant_id', 'work_order_id', 'released_slot'], 'wor_single_released_uq');
            $t->unique(['tenant_id', 'registration_key'], 'wor_registration_uq');
            $t->unique(['tenant_id', 'customer_id', 'work_order_id', 'id'], 'wor_context_uq');
            $t->foreign(['tenant_id', 'work_order_id', 'base_revision_id'], 'wor_base_fk')->references(['tenant_id', 'work_order_id', 'id'])->on('work_order_revisions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'coordinator_membership_id'], 'wor_coordinator_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
            $t->foreign(['tenant_id', 'abandoned_by_membership_id'], 'wor_abandoner_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });
        DB::statement('UPDATE work_order_revisions r JOIN work_orders o ON o.tenant_id=r.tenant_id AND o.id=r.work_order_id SET r.coordinator_membership_id=o.coordinator_membership_id');
        DB::statement("ALTER TABLE work_order_revisions DROP CHECK wor_initial, ADD CONSTRAINT wor_lifecycle_check CHECK (
            pdf_file_id IS NULL AND (expected_start_date IS NULL OR expected_delivery_date IS NULL OR expected_start_date<=expected_delivery_date)
            AND ((revision_no=0 AND base_revision_id IS NULL AND registration_key IS NULL) OR (revision_no>0 AND base_revision_id IS NOT NULL AND registration_key IS NOT NULL AND change_reason IS NOT NULL AND CHAR_LENGTH(TRIM(change_reason))>0))
            AND ((status='draft' AND released_at IS NULL AND released_by_membership_id IS NULL AND snapshot IS NULL AND abandoned_at IS NULL AND abandoned_by_membership_id IS NULL AND abandon_reason IS NULL)
            OR (status IN ('released','superseded') AND released_at IS NOT NULL AND released_by_membership_id IS NOT NULL AND snapshot IS NOT NULL AND scope IS NOT NULL AND coordinator_membership_id IS NOT NULL AND abandoned_at IS NULL AND abandoned_by_membership_id IS NULL AND abandon_reason IS NULL)
            OR (status='abandoned' AND revision_no>0 AND released_at IS NULL AND released_by_membership_id IS NULL AND snapshot IS NULL AND abandoned_at IS NOT NULL AND abandoned_by_membership_id IS NOT NULL AND abandon_reason IS NOT NULL AND CHAR_LENGTH(TRIM(abandon_reason))>0)))");

        Schema::table('work_order_revision_items', fn (Blueprint $t) => $t->foreignId('work_order_id')->nullable());
        DB::statement('UPDATE work_order_revision_items i JOIN work_order_revisions r ON r.tenant_id=i.tenant_id AND r.id=i.work_order_revision_id SET i.work_order_id=r.work_order_id');
        Schema::table('work_order_revision_items', function (Blueprint $t) {
            $t->unsignedBigInteger('work_order_id')->nullable(false)->change();
            $t->unique(['tenant_id', 'customer_id', 'work_order_id', 'id'], 'woi_order_context_uq');
            $t->foreign(['tenant_id', 'customer_id', 'work_order_id', 'work_order_revision_id'], 'woi_revision_context_fk')->references(['tenant_id', 'customer_id', 'work_order_id', 'id'])->on('work_order_revisions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'work_order_id', 'previous_item_id'], 'woi_previous_context_fk')->references(['tenant_id', 'customer_id', 'work_order_id', 'id'])->on('work_order_revision_items')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE work_order_revision_items DROP CHECK woi_plan, ADD CONSTRAINT woi_plan_check CHECK (source_proposal_item_id IS NULL AND line_no>0 AND quantity>0 AND (asset_id IS NULL OR (asset_type_id IS NOT NULL AND quantity=1)) AND (asset_type_id IS NULL OR quantity=FLOOR(quantity)) AND planned_mode IN ('field','laboratory'))");

        Schema::create('work_order_revision_discrepancies', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'customer_id', 'work_order_id', 'work_order_revision_id', 'discrepancy_id'] as $column) {
                $t->foreignId($column);
            }
            $t->unique(['tenant_id', 'work_order_revision_id', 'discrepancy_id'], 'wor_difference_uq');
            $t->foreign(['tenant_id', 'customer_id', 'work_order_id', 'work_order_revision_id'], 'wor_difference_revision_fk')->references(['tenant_id', 'customer_id', 'work_order_id', 'id'])->on('work_order_revisions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'work_order_id', 'discrepancy_id'], 'wor_difference_context_fk')->references(['tenant_id', 'customer_id', 'work_order_id', 'id'])->on('execution_discrepancies')->restrictOnDelete();
        });
        Schema::create('work_order_revision_execution_links', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'customer_id', 'work_order_id', 'work_order_revision_id', 'planned_item_id', 'execution_item_id'] as $column) {
                $t->foreignId($column);
            }
            $t->unique(['tenant_id', 'work_order_revision_id', 'execution_item_id'], 'wor_execution_once_uq');
            $t->foreign(['tenant_id', 'customer_id', 'work_order_id', 'work_order_revision_id'], 'wor_execution_revision_fk')->references(['tenant_id', 'customer_id', 'work_order_id', 'id'])->on('work_order_revisions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'work_order_revision_id', 'planned_item_id'], 'wor_execution_plan_fk')->references(['tenant_id', 'customer_id', 'work_order_revision_id', 'id'])->on('work_order_revision_items')->restrictOnDelete();
            $t->foreign(['tenant_id', 'work_order_id', 'execution_item_id'], 'wor_execution_context_fk')->references(['tenant_id', 'work_order_id', 'id'])->on('service_execution_items')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE operational_authorizations DROP CHECK oa_scope_check, ADD CONSTRAINT oa_scope_check CHECK (work_order_revision_id IS NOT NULL AND reference IS NOT NULL AND ((kind IN ('direct_order','revision_release') AND decision='authorized' AND execution_item_id IS NULL AND discrepancy_id IS NULL AND evidence_file_id IS NULL) OR (kind='scope_change' AND decision IN ('authorized','refused','acknowledged') AND discrepancy_id IS NOT NULL)))");
        DB::statement("ALTER TABLE discrepancy_events DROP CHECK difference_event_check, ADD CONSTRAINT difference_event_check CHECK (CHAR_LENGTH(TRIM(reason))>0 AND impact IN ('commercial','technical','both') AND scope IN ('items','whole_order') AND (
            (event_type IN ('assessment','reopened') AND blocking_status='blocking' AND disposition IS NULL AND reconciled_revision_id IS NULL AND matched_planned_item_id IS NULL)
            OR (event_type='resolution' AND disposition IS NOT NULL AND requires_revision=0 AND ((disposition='accepted_without_revision' AND blocking_status='non_blocking' AND authorization_id IS NOT NULL AND reconciled_revision_id IS NULL) OR (disposition='not_publish' AND blocking_status='blocking' AND matched_planned_item_id IS NULL AND reconciled_revision_id IS NULL) OR (disposition='revised_order' AND blocking_status='non_blocking' AND authorization_id IS NOT NULL AND reconciled_revision_id IS NOT NULL AND matched_planned_item_id IS NULL)))))");
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve revision history. Rollback requires an explicitly approved migration strategy.');
    }
};
