<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $t) {
            $t->foreignId('completed_by_membership_id')->nullable();
            $t->foreign(['tenant_id', 'completed_by_membership_id'], 'wo_completed_by_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE work_orders DROP CHECK wo_direct, ADD CONSTRAINT wo_direct CHECK (
            origin='direct' AND CHAR_LENGTH(TRIM(direct_reason))>0 AND source_proposal_revision_id IS NULL AND document_type='work_order'
            AND ((operational_status='draft' AND opened_at IS NULL AND document_number_id IS NULL AND current_released_revision_id IS NULL)
            OR (operational_status IN ('open','in_progress','completed') AND opened_at IS NOT NULL AND document_number_id IS NOT NULL AND current_released_revision_id IS NOT NULL AND coordinator_membership_id IS NOT NULL))
            AND ((operational_status='completed' AND completed_at IS NOT NULL AND completed_at>=opened_at AND completed_by_membership_id IS NOT NULL AND closure_reason IS NOT NULL AND CHAR_LENGTH(TRIM(closure_reason))>0)
            OR (operational_status<>'completed' AND completed_at IS NULL AND completed_by_membership_id IS NULL AND closure_reason IS NULL)))");

        Schema::table('operational_authorizations', fn (Blueprint $t) => $t->unique(['tenant_id', 'customer_id', 'work_order_id', 'id'], 'oa_order_context_uq'));
        DB::statement("ALTER TABLE operational_authorizations DROP CHECK oa_scope_check, ADD CONSTRAINT oa_scope_check CHECK (work_order_revision_id IS NOT NULL AND reference IS NOT NULL AND ((kind IN ('direct_order','revision_release') AND decision='authorized' AND execution_item_id IS NULL AND discrepancy_id IS NULL AND evidence_file_id IS NULL) OR (kind='scope_change' AND decision IN ('authorized','refused','acknowledged') AND discrepancy_id IS NOT NULL) OR (kind='final_disposition' AND decision='authorized' AND discrepancy_id IS NULL)))");

        Schema::create('work_order_item_dispositions', function (Blueprint $t) {
            $this->identity($t, 'work_order_revision_item_id', 'work_order_revision_items', 'wid');
            $t->decimal('quantity', 12, 3);
            $t->foreignId('execution_item_id')->nullable();
            $t->foreignId('discrepancy_id')->nullable();
            $t->foreign(['tenant_id', 'work_order_id', 'execution_item_id'], 'wid_execution_fk')->references(['tenant_id', 'work_order_id', 'id'])->on('service_execution_items')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'work_order_id', 'discrepancy_id'], 'wid_difference_fk')->references(['tenant_id', 'customer_id', 'work_order_id', 'id'])->on('execution_discrepancies')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE work_order_item_dispositions ADD CONSTRAINT wid_check CHECK (quantity>0 AND CHAR_LENGTH(TRIM(reason))>0 AND ((disposition='substituted' AND execution_item_id IS NOT NULL AND discrepancy_id IS NOT NULL) OR (disposition IN ('waived','not_performed') AND execution_item_id IS NULL AND discrepancy_id IS NULL)))");

        Schema::create('document_dispositions', fn (Blueprint $t) => $this->identity($t, 'execution_item_id', 'service_execution_items', 'dd'));
        DB::statement("ALTER TABLE document_dispositions ADD CONSTRAINT dd_check CHECK (disposition IN ('waived','not_publish') AND CHAR_LENGTH(TRIM(reason))>0)");
    }

    private function identity(Blueprint $t, string $target, string $table, string $prefix): void
    {
        $t->id();
        foreach (['tenant_id', 'customer_id', 'work_order_id', $target, 'authorization_id', 'actor_membership_id'] as $column) {
            $t->foreignId($column);
        }
        $t->foreignId('reverses_disposition_id')->nullable();
        $t->string('disposition', 32);
        $t->text('reason');
        $t->timestamp('created_at', 6);
        $t->unique(['tenant_id', $target, 'id'], $prefix.'_context_uq');
        $t->unique(['tenant_id', 'reverses_disposition_id'], $prefix.'_reverse_uq');
        $t->foreign(['tenant_id', $target, 'reverses_disposition_id'], $prefix.'_reverse_fk')->references(['tenant_id', $target, 'id'])->on($t->getTable())->restrictOnDelete();
        $t->foreign(['tenant_id', 'customer_id', 'work_order_id'], $prefix.'_order_fk')->references(['tenant_id', 'customer_id', 'id'])->on('work_orders')->restrictOnDelete();
        $columns = $prefix === 'wid' ? ['tenant_id', 'customer_id', 'work_order_id'] : ['tenant_id', 'work_order_id'];
        $t->foreign([...$columns, $target], $prefix.'_target_fk')->references([...$columns, 'id'])->on($table)->restrictOnDelete();
        $t->foreign(['tenant_id', 'customer_id', 'work_order_id', 'authorization_id'], $prefix.'_authorization_fk')->references(['tenant_id', 'customer_id', 'work_order_id', 'id'])->on('operational_authorizations')->restrictOnDelete();
        $t->foreign(['tenant_id', 'actor_membership_id'], $prefix.'_actor_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
    }

    public function down(): void
    {
        if (DB::table('work_orders')->where('operational_status', 'completed')->exists() || DB::table('work_order_item_dispositions')->exists() || DB::table('document_dispositions')->exists()) {
            throw new RuntimeException('Preserve o histórico de encerramento e destinações.');
        }
        Schema::dropIfExists('document_dispositions');
        Schema::dropIfExists('work_order_item_dispositions');
        DB::statement("ALTER TABLE operational_authorizations DROP CHECK oa_scope_check, ADD CONSTRAINT oa_scope_check CHECK (work_order_revision_id IS NOT NULL AND reference IS NOT NULL AND ((kind IN ('direct_order','revision_release') AND decision='authorized' AND execution_item_id IS NULL AND discrepancy_id IS NULL AND evidence_file_id IS NULL) OR (kind='scope_change' AND decision IN ('authorized','refused','acknowledged') AND discrepancy_id IS NOT NULL)))");
        Schema::table('operational_authorizations', fn (Blueprint $t) => $t->dropUnique('oa_order_context_uq'));
        DB::statement("ALTER TABLE work_orders DROP CHECK wo_direct, ADD CONSTRAINT wo_direct CHECK (origin='direct' AND CHAR_LENGTH(TRIM(direct_reason))>0 AND source_proposal_revision_id IS NULL AND document_type='work_order' AND ((operational_status='draft' AND opened_at IS NULL AND document_number_id IS NULL AND current_released_revision_id IS NULL) OR (operational_status IN ('open','in_progress') AND opened_at IS NOT NULL AND document_number_id IS NOT NULL AND current_released_revision_id IS NOT NULL AND coordinator_membership_id IS NOT NULL)))");
        Schema::table('work_orders', function (Blueprint $t) {
            $t->dropForeign('wo_completed_by_fk');
            $t->dropColumn('completed_by_membership_id');
        });
    }
};
