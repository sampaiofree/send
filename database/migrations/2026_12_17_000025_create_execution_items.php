<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('service_executions', 'execution_context_uq')) {
            Schema::table('service_executions', fn (Blueprint $t) => $t->unique(['tenant_id', 'customer_id', 'work_order_id', 'reference_work_order_revision_id', 'id'], 'execution_context_uq'));
        }
        if (! Schema::hasIndex('work_order_revision_items', 'plan_item_context_uq')) {
            Schema::table('work_order_revision_items', fn (Blueprint $t) => $t->unique(['tenant_id', 'customer_id', 'work_order_revision_id', 'id'], 'plan_item_context_uq'));
        }

        Schema::create('service_execution_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            foreach (['customer_id', 'work_order_id', 'service_execution_id', 'reference_work_order_revision_id', 'service_id', 'responsible_membership_id', 'created_by_membership_id'] as $column) {
                $t->foreignId($column);
            }
            foreach (['planned_item_id', 'asset_id', 'repeated_from_item_id', 'current_technical_record_id'] as $column) {
                $t->foreignId($column)->nullable();
            }
            $t->decimal('quantity', 12, 3);
            $t->string('status', 32);
            $t->string('classification', 32)->nullable();
            $t->boolean('requires_document');
            $t->boolean('requires_technical_approval');
            $t->date('performed_on')->nullable();
            $t->dateTime('started_at', 6)->nullable();
            $t->dateTime('ended_at', 6)->nullable();
            $t->json('asset_snapshot')->nullable();
            $t->json('service_snapshot');
            $t->json('location_snapshot');
            $t->text('non_execution_reason')->nullable();
            $t->text('notes')->nullable();
            $t->uuid('registration_key');
            $t->timestamps(6);
            $t->unique(['tenant_id', 'id']);
            $t->unique(['tenant_id', 'customer_id', 'id'], 'execution_item_customer_uq');
            $t->unique(['tenant_id', 'work_order_id', 'id'], 'execution_item_order_uq');
            $t->unique(['tenant_id', 'customer_id', 'service_execution_id', 'id'], 'execution_item_visit_uq');
            $t->unique(['tenant_id', 'registration_key'], 'execution_item_request_uq');
            $t->index(['tenant_id', 'work_order_id', 'status'], 'execution_item_order_idx');
            $t->index(['tenant_id', 'service_execution_id', 'status'], 'execution_item_visit_idx');
            $t->index(['tenant_id', 'planned_item_id']);
            $t->index(['tenant_id', 'asset_id', 'service_id', 'performed_on', 'id'], 'execution_item_asset_idx');
            $t->foreign(['tenant_id', 'customer_id', 'work_order_id', 'reference_work_order_revision_id', 'service_execution_id'], 'item_execution_fk')->references(['tenant_id', 'customer_id', 'work_order_id', 'reference_work_order_revision_id', 'id'])->on('service_executions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'reference_work_order_revision_id', 'planned_item_id'], 'item_planned_fk')->references(['tenant_id', 'customer_id', 'work_order_revision_id', 'id'])->on('work_order_revision_items')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'asset_id'], 'item_asset_fk')->references(['tenant_id', 'customer_id', 'id'])->on('assets')->restrictOnDelete();
            $t->foreign(['tenant_id', 'work_order_id', 'repeated_from_item_id'], 'item_repeat_fk')->references(['tenant_id', 'work_order_id', 'id'])->on('service_execution_items')->restrictOnDelete();
            $t->foreign(['tenant_id', 'service_id'], 'item_service_fk')->references(['tenant_id', 'id'])->on('services')->restrictOnDelete();
            foreach (['responsible_membership_id', 'created_by_membership_id'] as $column) {
                $t->foreign(['tenant_id', $column], 'item_'.$column.'_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
            }
        });
        DB::statement("ALTER TABLE service_execution_items ADD CONSTRAINT execution_item_check CHECK (
            quantity>0 AND (asset_id IS NULL OR quantity=1) AND (classification IS NULL OR classification IN ('accredited','non_accredited'))
            AND status IN ('pending','in_progress','performed','not_performed','interrupted')
            AND (status<>'performed' OR performed_on IS NOT NULL)
            AND (status NOT IN ('not_performed','interrupted') OR (non_execution_reason IS NOT NULL AND CHAR_LENGTH(TRIM(non_execution_reason))>0))
            AND (ended_at IS NULL OR (started_at IS NOT NULL AND ended_at>=started_at)))");

        Schema::create('technical_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignId('customer_id');
            $t->foreignId('execution_item_id');
            $t->unsignedInteger('version_no');
            $t->string('schema_key', 100)->nullable();
            $t->unsignedInteger('schema_version')->nullable();
            $t->json('data');
            $t->foreignId('created_by_membership_id');
            $t->text('change_reason')->nullable();
            $t->char('content_hash', 64);
            $t->timestamps(6);
            $t->unique(['tenant_id', 'execution_item_id', 'version_no'], 'technical_record_version_uq');
            $t->unique(['tenant_id', 'customer_id', 'execution_item_id', 'id'], 'technical_record_item_uq');
            $t->foreign(['tenant_id', 'customer_id', 'execution_item_id'], 'technical_record_execution_item_fk')->references(['tenant_id', 'customer_id', 'id'])->on('service_execution_items')->restrictOnDelete();
            $t->foreign(['tenant_id', 'created_by_membership_id'], 'technical_record_creator_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });
        Schema::table('service_execution_items', fn (Blueprint $t) => $t->foreign(['tenant_id', 'customer_id', 'id', 'current_technical_record_id'], 'execution_item_current_technical_fk')->references(['tenant_id', 'customer_id', 'execution_item_id', 'id'])->on('technical_records')->restrictOnDelete());

        Schema::create('execution_discrepancies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            foreach (['customer_id', 'work_order_id', 'reference_revision_id', 'execution_item_id', 'detected_by_membership_id'] as $column) {
                $t->foreignId($column);
            }
            $t->foreignId('planned_item_id')->nullable();
            $t->string('kind', 32);
            $t->string('impact', 32)->default('unclassified');
            $t->string('scope', 16)->default('items');
            $t->string('blocking_status', 32)->default('unassessed');
            $t->string('status', 32)->default('pending');
            $t->char('dedupe_key', 64);
            $t->dateTime('detected_at', 6);
            $t->text('description');
            $t->decimal('expected_quantity', 12, 3)->nullable();
            $t->decimal('actual_quantity', 12, 3)->nullable();
            $t->foreignId('current_resolution_id')->nullable();
            $t->timestamps(6);
            $t->unique(['tenant_id', 'work_order_id', 'dedupe_key'], 'execution_discrepancy_dedupe_uq');
            $t->index(['tenant_id', 'work_order_id', 'status', 'blocking_status'], 'execution_discrepancy_status_idx');
            $t->foreign(['tenant_id', 'customer_id', 'work_order_id'], 'discrepancy_order_fk')->references(['tenant_id', 'customer_id', 'id'])->on('work_orders')->restrictOnDelete();
            $t->foreign(['tenant_id', 'work_order_id', 'reference_revision_id'], 'discrepancy_revision_fk')->references(['tenant_id', 'work_order_id', 'id'])->on('work_order_revisions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'reference_revision_id', 'planned_item_id'], 'discrepancy_plan_fk')->references(['tenant_id', 'customer_id', 'work_order_revision_id', 'id'])->on('work_order_revision_items')->restrictOnDelete();
            $t->foreign(['tenant_id', 'work_order_id', 'execution_item_id'], 'discrepancy_item_fk')->references(['tenant_id', 'work_order_id', 'id'])->on('service_execution_items')->restrictOnDelete();
            $t->foreign(['tenant_id', 'detected_by_membership_id'], 'discrepancy_detector_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE execution_discrepancies ADD CONSTRAINT discrepancy_initial_check CHECK (current_resolution_id IS NULL AND scope='items' AND impact='unclassified' AND blocking_status='unassessed' AND status='pending')");

        Schema::create('execution_attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            foreach (['customer_id', 'service_execution_id', 'execution_item_id', 'stored_file_id', 'created_by_membership_id'] as $column) {
                $t->foreignId($column);
            }
            $t->foreignId('technical_record_id')->nullable();
            $t->string('purpose', 32);
            $t->text('description')->nullable();
            $t->timestamps(6);
            $t->unique(['tenant_id', 'stored_file_id']);
            $t->index(['tenant_id', 'service_execution_id', 'execution_item_id'], 'attachment_item_idx');
            $t->foreign(['tenant_id', 'customer_id', 'service_execution_id', 'execution_item_id'], 'attachment_execution_fk')->references(['tenant_id', 'customer_id', 'service_execution_id', 'id'])->on('service_execution_items')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'execution_item_id', 'technical_record_id'], 'attachment_record_fk')->references(['tenant_id', 'customer_id', 'execution_item_id', 'id'])->on('technical_records')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'stored_file_id'], 'attachment_file_fk')->references(['tenant_id', 'customer_id', 'id'])->on('stored_files')->restrictOnDelete();
            $t->foreign(['tenant_id', 'created_by_membership_id'], 'attachment_creator_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE stored_files DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence','demo_pdf','execution_attachment'))");
        DB::statement("ALTER TABLE stored_files ADD CONSTRAINT files_execution_customer_check CHECK (purpose<>'execution_attachment' OR customer_id IS NOT NULL)");
    }

    public function down(): void
    {
        foreach (['execution_attachments', 'execution_discrepancies', 'technical_records', 'service_execution_items'] as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Preserve o histórico de execução antes da reversão.');
            }
        }
        if (DB::table('stored_files')->where('purpose', 'execution_attachment')->exists()) {
            throw new RuntimeException('Preserve os arquivos de execução antes da reversão.');
        }

        DB::statement("ALTER TABLE stored_files DROP CHECK files_execution_customer_check, DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence','demo_pdf'))");
        Schema::drop('execution_attachments');
        Schema::drop('execution_discrepancies');
        Schema::table('service_execution_items', fn (Blueprint $t) => $t->dropForeign('execution_item_current_technical_fk'));
        Schema::drop('technical_records');
        Schema::drop('service_execution_items');
        // The additive context indexes may now support the existing parent FKs.
        // Keep them so the original constraints remain intact during rollback.
    }
};
