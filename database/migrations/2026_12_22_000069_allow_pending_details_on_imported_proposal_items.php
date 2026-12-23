<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Imported lines can await commercial details. Keep the existing price,
        // quantity, mode and tenant checks, including the composite service FK.
        DB::statement('ALTER TABLE proposal_items
            MODIFY service_id BIGINT UNSIGNED NULL,
            MODIFY planned_mode VARCHAR(16) NULL,
            MODIFY unit_price DECIMAL(14,2) NULL,
            MODIFY line_total DECIMAL(14,2) NULL,
            ADD needs_completion BOOLEAN NOT NULL DEFAULT FALSE,
            ADD CONSTRAINT pi_import_check CHECK (
                ((needs_completion = 1 AND source_request_item_id IS NOT NULL AND service_snapshot IS NULL)
                OR (needs_completion = 0 AND service_id IS NOT NULL AND planned_mode IS NOT NULL AND unit_price IS NOT NULL))
                AND ((unit_price IS NULL AND line_total IS NULL AND discount = 0)
                    OR (unit_price IS NOT NULL AND line_total IS NOT NULL))
            )');
    }

    public function down(): void
    {
        throw_if(DB::table('proposal_items')->where('needs_completion', true)->exists(),
            RuntimeException::class, 'Complete os itens importados antes de reverter.');

        DB::statement('ALTER TABLE proposal_items
            DROP CHECK pi_import_check, DROP COLUMN needs_completion,
            MODIFY service_id BIGINT UNSIGNED NOT NULL,
            MODIFY planned_mode VARCHAR(16) NOT NULL,
            MODIFY unit_price DECIMAL(14,2) NOT NULL,
            MODIFY line_total DECIMAL(14,2) NOT NULL');
    }
};
