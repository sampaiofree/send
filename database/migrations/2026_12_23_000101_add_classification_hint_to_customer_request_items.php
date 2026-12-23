<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Existing requests have no reliable record of the classification used when priced.
        DB::statement("ALTER TABLE customer_request_items
            ADD classification_hint VARCHAR(32) NULL,
            ADD CONSTRAINT cri_classification_check CHECK (
                classification_hint IS NULL OR (service_id IS NOT NULL
                    AND CAST(classification_hint AS BINARY) IN ('accredited', 'non_accredited', 'not_applicable'))
            )");
    }

    public function down(): void
    {
        if (DB::table('customer_request_items')->whereNotNull('classification_hint')->exists()) {
            throw new RuntimeException('Preserve as classificações registradas nas solicitações.');
        }
        DB::statement('ALTER TABLE customer_request_items DROP CHECK cri_classification_check, DROP COLUMN classification_hint');
    }
};
