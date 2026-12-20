<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE customer_requests DROP CHECK cr_status_check, ADD CONSTRAINT cr_status_check CHECK (
            (status IN ('draft','awaiting_proposal','converted','linked') AND cancellation_reason IS NULL)
            OR (status='cancelled' AND cancellation_reason IS NOT NULL AND CHAR_LENGTH(TRIM(cancellation_reason))>0))");
        DB::statement("ALTER TABLE customer_request_conversions
            ADD link_type ENUM('conversion','receipt') NOT NULL DEFAULT 'conversion'");
        DB::statement('ALTER TABLE asset_custody_events
            MODIFY work_order_id BIGINT UNSIGNED NULL,
            ADD customer_request_id BIGINT UNSIGNED NULL,
            ADD INDEX custody_request_current_idx (tenant_id, customer_request_id, asset_id, id),
            ADD CONSTRAINT custody_origin_check CHECK (
                (work_order_id IS NOT NULL AND customer_request_id IS NULL)
                OR (work_order_id IS NULL AND customer_request_id IS NOT NULL AND execution_item_id IS NULL)),
            ADD CONSTRAINT custody_request_fk FOREIGN KEY (tenant_id, customer_id, customer_request_id)
                REFERENCES customer_requests (tenant_id, customer_id, id) ON DELETE RESTRICT');

        // Only an accepted proposal connects the two histories. Each join is at most one row.
        DB::statement("CREATE SQL SECURITY INVOKER VIEW asset_custody_history AS
            SELECT e.*, COALESCE(e.work_order_id, accepted.id) AS related_order_id,
                   COALESCE(e.customer_request_id, origin.customer_request_id) AS related_request_id
            FROM asset_custody_events e
            LEFT JOIN customer_request_conversions link ON link.tenant_id=e.tenant_id
                AND link.customer_id=e.customer_id AND link.customer_request_id=e.customer_request_id
            LEFT JOIN work_orders accepted ON accepted.tenant_id=e.tenant_id AND accepted.customer_id=e.customer_id
                AND accepted.source_proposal_id=link.proposal_id AND accepted.origin='proposal'
            LEFT JOIN work_orders wo ON wo.tenant_id=e.tenant_id AND wo.customer_id=e.customer_id
                AND wo.id=e.work_order_id AND wo.origin='proposal'
            LEFT JOIN customer_request_conversions origin ON origin.tenant_id=e.tenant_id
                AND origin.customer_id=e.customer_id AND origin.proposal_id=wo.source_proposal_id");
    }

    public function down(): void
    {
        if (DB::table('asset_custody_events')->whereNotNull('customer_request_id')->exists()
            || DB::table('customer_request_conversions')->where('link_type', 'receipt')->exists()
            || DB::table('customer_requests')->where('status', 'linked')->exists()) {
            throw new RuntimeException('Preserve as solicitações e o histórico de custódia.');
        }

        DB::statement('DROP VIEW asset_custody_history');
        DB::statement('ALTER TABLE asset_custody_events DROP FOREIGN KEY custody_request_fk,
            DROP CHECK custody_origin_check, DROP INDEX custody_request_current_idx,
            DROP COLUMN customer_request_id, MODIFY work_order_id BIGINT UNSIGNED NOT NULL');
        DB::statement('ALTER TABLE customer_request_conversions DROP COLUMN link_type');
        DB::statement("ALTER TABLE customer_requests DROP CHECK cr_status_check, ADD CONSTRAINT cr_status_check CHECK (
            (status IN ('draft','awaiting_proposal','converted') AND cancellation_reason IS NULL)
            OR (status='cancelled' AND cancellation_reason IS NOT NULL AND CHAR_LENGTH(TRIM(cancellation_reason))>0))");
    }
};
