<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Existing plans keep their state. Never infer a historical opening from the release date.
        DB::statement("ALTER TABLE work_orders ADD planning_started_at DATETIME(6) NULL,
            ADD planning_started_by_membership_id BIGINT UNSIGNED NULL,
            ADD CONSTRAINT wo_planner_fk FOREIGN KEY (tenant_id, planning_started_by_membership_id) REFERENCES tenant_user (tenant_id, id),
            ADD CONSTRAINT wo_planning_start CHECK (
                (planning_started_at IS NULL) = (planning_started_by_membership_id IS NULL)
                AND (operational_status <> 'awaiting_opening' OR
                    (origin='proposal' AND coordinator_membership_id IS NULL AND planning_started_at IS NULL))
                AND (opened_at IS NULL OR planning_started_at IS NULL OR opened_at >= planning_started_at)
            ),
            DROP CHECK wo_direct, ADD CONSTRAINT wo_direct CHECK (
            CHAR_LENGTH(TRIM(direct_reason))>0 AND document_type='work_order'
            AND ((origin='direct' AND source_proposal_revision_id IS NULL AND (source_proposal_id IS NULL OR operational_status IN ('draft','cancelled')))
                OR (origin='proposal' AND source_proposal_id IS NOT NULL AND source_proposal_revision_id IS NOT NULL))
            AND ((operational_status IN ('awaiting_opening','draft','cancelled') AND opened_at IS NULL AND document_number_id IS NULL AND current_released_revision_id IS NULL)
            OR (operational_status IN ('open','in_progress','completed','cancelled') AND opened_at IS NOT NULL AND document_number_id IS NOT NULL AND current_released_revision_id IS NOT NULL AND coordinator_membership_id IS NOT NULL))
            AND ((operational_status='completed' AND completed_at IS NOT NULL AND completed_at>=opened_at AND completed_by_membership_id IS NOT NULL AND closure_reason IS NOT NULL AND CHAR_LENGTH(TRIM(closure_reason))>0)
            OR (operational_status<>'completed' AND completed_at IS NULL AND completed_by_membership_id IS NULL AND closure_reason IS NULL)))");
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve o histórico de abertura das ordens de serviço.');
    }
};
