<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function identity(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
        $table->foreignId('customer_id');
        $table->timestamps();
        $table->unique(['tenant_id', 'id']);
        $this->link($table, 'customer_id', 'customers');
    }

    private function link(Blueprint $table, string $column, string $target, bool $customer = false): void
    {
        $prefix = $customer ? ['tenant_id', 'customer_id'] : ['tenant_id'];
        $table->foreign([...$prefix, $column], $table->getTable().'_'.$column.'_fk')->references([...$prefix, 'id'])->on($target)->restrictOnDelete();
    }

    public function up(): void
    {
        Schema::create('work_orders', function (Blueprint $table) {
            $this->identity($table);
            $table->string('document_type', 32)->default('work_order');
            $table->foreignId('document_number_id')->nullable();
            $table->foreignId('source_proposal_revision_id')->nullable();
            $table->string('origin', 16)->default('direct');
            $table->text('direct_reason');
            $table->foreignId('current_released_revision_id')->nullable();
            $table->string('operational_status', 32)->default('draft');
            $table->foreignId('coordinator_membership_id')->nullable();
            $table->foreignId('created_by_membership_id');
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('closure_reason')->nullable();
            $table->unique(['tenant_id', 'customer_id', 'id']);
            $table->unique(['tenant_id', 'document_number_id']);
            $table->index(['tenant_id', 'customer_id', 'operational_status'], 'wo_customer_idx');
            $table->index(['tenant_id', 'coordinator_membership_id', 'operational_status'], 'wo_coordinator_idx');
            $table->foreign(['tenant_id', 'document_number_id', 'document_type'], 'wo_number_fk')->references(['tenant_id', 'id', 'document_type'])->on('document_numbers')->restrictOnDelete();
            $this->link($table, 'created_by_membership_id', 'tenant_user');
            $this->link($table, 'coordinator_membership_id', 'tenant_user');
        });

        Schema::create('work_order_revisions', function (Blueprint $table) {
            $this->identity($table);
            $table->foreignId('work_order_id');
            $table->unsignedInteger('revision_no')->default(0);
            $table->string('status', 32)->default('draft');
            $table->foreignId('customer_contact_id')->nullable();
            $table->foreignId('default_location_id')->nullable();
            $table->text('scope')->nullable();
            $table->date('expected_start_date')->nullable();
            $table->date('expected_delivery_date')->nullable();
            $table->string('purchase_order_reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->json('snapshot')->nullable();
            $table->foreignId('pdf_file_id')->nullable();
            $table->foreignId('created_by_membership_id');
            $table->foreignId('released_by_membership_id')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->text('change_reason')->nullable();
            $table->unique(['tenant_id', 'work_order_id', 'revision_no'], 'wor_revision_uq');
            $table->unique(['tenant_id', 'work_order_id', 'id'], 'wor_order_uq');
            $table->unique(['tenant_id', 'customer_id', 'id'], 'wor_customer_uq');
            $this->link($table, 'work_order_id', 'work_orders', true);
            $this->link($table, 'customer_contact_id', 'customer_contacts', true);
            $this->link($table, 'default_location_id', 'customer_locations', true);
            $this->link($table, 'pdf_file_id', 'stored_files', true);
            $this->link($table, 'created_by_membership_id', 'tenant_user');
            $this->link($table, 'released_by_membership_id', 'tenant_user');
        });
        Schema::table('work_orders', fn (Blueprint $table) => $table->foreign(['tenant_id', 'id', 'current_released_revision_id'], 'wo_released_fk')->references(['tenant_id', 'work_order_id', 'id'])->on('work_order_revisions')->restrictOnDelete());

        Schema::create('work_order_revision_items', function (Blueprint $table) {
            $this->identity($table);
            $table->foreignId('work_order_revision_id');
            $table->unsignedInteger('line_no');
            $table->uuid('lineage_key');
            $table->foreignId('source_proposal_item_id')->nullable();
            $table->foreignId('previous_item_id')->nullable();
            $table->foreignId('service_id');
            $table->foreignId('asset_type_id')->nullable();
            $table->foreignId('asset_id')->nullable();
            $table->foreignId('customer_location_id')->nullable();
            $table->decimal('quantity', 12, 3);
            $table->string('classification_hint', 32)->nullable();
            $table->string('planned_mode', 16)->nullable();
            $table->text('description');
            $table->text('notes')->nullable();
            $table->json('planning_snapshot')->nullable();
            $table->unique(['tenant_id', 'work_order_revision_id', 'line_no'], 'woi_line_uq');
            $table->unique(['tenant_id', 'work_order_revision_id', 'lineage_key'], 'woi_key_uq');
            $table->index(['tenant_id', 'lineage_key'], 'woi_lineage_idx');
            $this->link($table, 'work_order_revision_id', 'work_order_revisions', true);
            $this->link($table, 'previous_item_id', 'work_order_revision_items');
            $this->link($table, 'service_id', 'services');
            $this->link($table, 'asset_type_id', 'asset_types');
            $this->link($table, 'asset_id', 'assets', true);
            $this->link($table, 'customer_location_id', 'customer_locations', true);
        });
        Schema::create('operational_authorizations', function (Blueprint $table) {
            $this->identity($table);
            $table->foreignId('work_order_id');
            $table->foreignId('work_order_revision_id')->nullable();
            $table->foreignId('execution_item_id')->nullable();
            $table->foreignId('discrepancy_id')->nullable();
            $table->string('kind', 32);
            $table->string('decision', 32);
            $table->string('authorized_by_name');
            $table->foreignId('authorized_by_membership_id')->nullable();
            $table->timestamp('occurred_at');
            $table->string('method', 32);
            $table->text('scope');
            $table->string('reference')->nullable();
            $table->foreignId('evidence_file_id')->nullable();
            $table->foreignId('recorded_by_membership_id');
            $this->link($table, 'work_order_id', 'work_orders', true);
            $table->foreign(['tenant_id', 'work_order_id', 'work_order_revision_id'], 'oa_revision_fk')->references(['tenant_id', 'work_order_id', 'id'])->on('work_order_revisions')->restrictOnDelete();
            $this->link($table, 'authorized_by_membership_id', 'tenant_user');
            $this->link($table, 'recorded_by_membership_id', 'tenant_user');
            $this->link($table, 'evidence_file_id', 'stored_files', true);
        });

        // Open deferred references only with the corresponding module and composite FKs.
        DB::statement("ALTER TABLE work_orders ADD CONSTRAINT wo_direct CHECK (
            origin='direct' AND CHAR_LENGTH(TRIM(direct_reason))>0 AND source_proposal_revision_id IS NULL AND document_type='work_order'
            AND ((operational_status='draft' AND opened_at IS NULL AND document_number_id IS NULL AND current_released_revision_id IS NULL)
            OR (operational_status='open' AND opened_at IS NOT NULL AND document_number_id IS NOT NULL AND current_released_revision_id IS NOT NULL AND coordinator_membership_id IS NOT NULL)))");
        DB::statement("ALTER TABLE work_order_revisions ADD CONSTRAINT wor_initial CHECK (
            revision_no=0 AND pdf_file_id IS NULL AND (expected_start_date IS NULL OR expected_delivery_date IS NULL OR expected_start_date<=expected_delivery_date)
            AND ((status='draft' AND released_at IS NULL AND released_by_membership_id IS NULL AND snapshot IS NULL)
            OR (status='released' AND released_at IS NOT NULL AND released_by_membership_id IS NOT NULL AND snapshot IS NOT NULL AND scope IS NOT NULL)))");
        DB::statement("ALTER TABLE work_order_revision_items ADD CONSTRAINT woi_plan CHECK (
            source_proposal_item_id IS NULL AND previous_item_id IS NULL AND line_no>0 AND quantity>0
            AND (asset_id IS NULL OR (asset_type_id IS NOT NULL AND quantity=1))
            AND (asset_type_id IS NULL OR quantity=FLOOR(quantity)) AND planned_mode IN ('field','laboratory'))");
        DB::statement("ALTER TABLE operational_authorizations ADD CONSTRAINT oa_direct CHECK (
            execution_item_id IS NULL AND discrepancy_id IS NULL AND evidence_file_id IS NULL
            AND kind='direct_order' AND decision='authorized' AND work_order_revision_id IS NOT NULL AND reference IS NOT NULL)");
    }

    public function down(): void
    {
        Schema::dropIfExists('operational_authorizations');
        Schema::dropIfExists('work_order_revision_items');
        Schema::table('work_orders', fn (Blueprint $table) => $table->dropForeign('wo_released_fk'));
        Schema::dropIfExists('work_order_revisions');
        Schema::dropIfExists('work_orders');
    }
};
