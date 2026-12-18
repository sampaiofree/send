<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_executions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id');
            $table->foreignId('work_order_id');
            $table->foreignId('reference_work_order_revision_id');
            $table->foreignId('customer_location_id')->nullable();
            $table->string('mode', 16);
            $table->json('location_snapshot');
            $table->foreignId('responsible_membership_id');
            $table->string('status', 32)->default('open');
            $table->dateTime('started_at', 6)->nullable();
            $table->dateTime('ended_at', 6)->nullable();
            $table->foreignId('created_by_membership_id');
            $table->text('notes')->nullable();
            $table->uuid('registration_key');
            $table->timestamps(6);
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'customer_id', 'id'], 'exe_customer_uq');
            $table->unique(['tenant_id', 'work_order_id', 'id'], 'exe_order_uq');
            $table->unique(['tenant_id', 'registration_key'], 'exe_registration_uq');
            $table->index(['tenant_id', 'work_order_id', 'status'], 'exe_order_status_idx');
            $table->index(['tenant_id', 'responsible_membership_id', 'status'], 'exe_responsible_idx');
            $table->foreign(['tenant_id', 'customer_id', 'work_order_id'], 'exe_order_fk')->references(['tenant_id', 'customer_id', 'id'])->on('work_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'work_order_id', 'reference_work_order_revision_id'], 'exe_revision_fk')->references(['tenant_id', 'work_order_id', 'id'])->on('work_order_revisions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id', 'customer_location_id'], 'exe_location_fk')->references(['tenant_id', 'customer_id', 'id'])->on('customer_locations')->restrictOnDelete();
            foreach (['responsible_membership_id', 'created_by_membership_id'] as $column) {
                $table->foreign(['tenant_id', $column], 'exe_'.$column.'_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
            }
        });

        DB::statement("ALTER TABLE service_executions ADD CONSTRAINT exe_state CHECK (
            mode IN ('field','laboratory') AND JSON_TYPE(location_snapshot)='OBJECT'
            AND ((status='open' AND started_at IS NULL AND ended_at IS NULL)
            OR (status='in_progress' AND started_at IS NOT NULL AND ended_at IS NULL)
            OR (status='completed' AND started_at IS NOT NULL AND ended_at IS NOT NULL AND ended_at>=started_at)))");

        DB::statement('ALTER TABLE work_orders DROP CHECK wo_direct');
        $this->orderConstraint("'open','in_progress'");
    }

    public function down(): void
    {
        // A rollback with recorded work must be explicitly handled without deleting history.
        if (DB::table('service_executions')->exists()) {
            throw new RuntimeException('Existem visitas registradas. Preserve o histórico de execução.');
        }

        DB::statement('ALTER TABLE work_orders DROP CHECK wo_direct');
        $this->orderConstraint("'open'");
        Schema::dropIfExists('service_executions');
    }

    private function orderConstraint(string $releasedStates): void
    {
        DB::statement("ALTER TABLE work_orders ADD CONSTRAINT wo_direct CHECK (
            origin='direct' AND CHAR_LENGTH(TRIM(direct_reason))>0 AND source_proposal_revision_id IS NULL AND document_type='work_order'
            AND ((operational_status='draft' AND opened_at IS NULL AND document_number_id IS NULL AND current_released_revision_id IS NULL)
            OR (operational_status IN ($releasedStates) AND opened_at IS NOT NULL AND document_number_id IS NOT NULL AND current_released_revision_id IS NOT NULL AND coordinator_membership_id IS NOT NULL)))");
    }
};
