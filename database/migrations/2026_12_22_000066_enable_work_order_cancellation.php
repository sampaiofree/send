<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('cancelled_by_membership_id')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->foreign(['tenant_id', 'cancelled_by_membership_id'], 'wo_cancelled_by_fk')->references(['tenant_id', 'id'])->on('tenant_user');
        });

        // Cancellation preserves both unreleased drafts and already numbered plans.
        DB::statement("ALTER TABLE work_orders DROP CHECK wo_direct, ADD CONSTRAINT wo_direct CHECK (
            CHAR_LENGTH(TRIM(direct_reason))>0 AND document_type='work_order'
            AND ((origin='direct' AND source_proposal_revision_id IS NULL AND (source_proposal_id IS NULL OR operational_status IN ('draft','cancelled')))
                OR (origin='proposal' AND source_proposal_id IS NOT NULL AND source_proposal_revision_id IS NOT NULL))
            AND ((operational_status IN ('draft','cancelled') AND opened_at IS NULL AND document_number_id IS NULL AND current_released_revision_id IS NULL)
            OR (operational_status IN ('open','in_progress','completed','cancelled') AND opened_at IS NOT NULL AND document_number_id IS NOT NULL AND current_released_revision_id IS NOT NULL AND coordinator_membership_id IS NOT NULL))
            AND ((operational_status='completed' AND completed_at IS NOT NULL AND completed_at>=opened_at AND completed_by_membership_id IS NOT NULL AND closure_reason IS NOT NULL AND CHAR_LENGTH(TRIM(closure_reason))>0)
            OR (operational_status<>'completed' AND completed_at IS NULL AND completed_by_membership_id IS NULL AND closure_reason IS NULL)))");
        DB::statement("ALTER TABLE work_orders ADD CONSTRAINT wo_cancellation_check CHECK (
            (operational_status='cancelled' AND cancelled_at IS NOT NULL AND cancelled_by_membership_id IS NOT NULL
                AND cancellation_reason IS NOT NULL AND CHAR_LENGTH(TRIM(cancellation_reason))>0)
            OR (operational_status<>'cancelled' AND cancelled_at IS NULL AND cancelled_by_membership_id IS NULL AND cancellation_reason IS NULL))");
        DB::table('permissions')->insertOrIgnore(['key' => 'work_orders.cancel']);
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve o histórico de cancelamento das ordens de serviço.');
    }
};
