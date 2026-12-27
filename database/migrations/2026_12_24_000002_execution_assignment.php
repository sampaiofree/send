<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE service_execution_items
            ADD queued BOOLEAN NOT NULL DEFAULT FALSE,
            ADD assignment_version BIGINT UNSIGNED NOT NULL DEFAULT 0,
            ADD owns_equipment_link BOOLEAN NOT NULL DEFAULT FALSE,
            ADD INDEX occurrence_asset (tenant_id,asset_id,status),
            ADD CONSTRAINT queue_state CHECK (queued=0 OR (queued=1 AND status='in_progress')),
            DROP CHECK execution_item_check,
            ADD CONSTRAINT execution_state_check CHECK (
            quantity>0 AND (asset_id IS NULL OR quantity=1) AND (classification IS NULL OR classification IN ('accredited','non_accredited'))
            AND status IN ('pending','in_progress','performed','not_performed','interrupted','cancelled')
            AND (status<>'performed' OR performed_on IS NOT NULL)
            AND (status NOT IN ('not_performed','interrupted','cancelled') OR (non_execution_reason IS NOT NULL AND CHAR_LENGTH(TRIM(non_execution_reason))>0))
            AND (ended_at IS NULL OR (started_at IS NOT NULL AND ended_at>=started_at)))");
    }

    public function down(): void
    {
        throw new LogicException('Preserve o histórico de atribuições e cancelamentos. Aplique uma migração corretiva.');
    }
};
