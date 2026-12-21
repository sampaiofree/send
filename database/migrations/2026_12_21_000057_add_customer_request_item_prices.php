<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE customer_request_items
            ADD suggested_price DECIMAL(14,2) NULL,
            ADD negotiated_price DECIMAL(14,2) NULL,
            ADD CONSTRAINT cri_prices_check CHECK (
                (service_id IS NOT NULL OR (suggested_price IS NULL AND negotiated_price IS NULL))
                AND (suggested_price IS NULL OR suggested_price >= 0)
                AND (negotiated_price IS NULL OR negotiated_price >= 0)
                AND COALESCE(ROUND(quantity * COALESCE(negotiated_price, suggested_price), 2), 0) <= 999999999999.99
            )');
    }

    public function down(): void
    {
        if (DB::table('customer_request_items')->whereNotNull('suggested_price')->orWhereNotNull('negotiated_price')->exists()) {
            throw new RuntimeException('Preserve os preços registrados nas solicitações.');
        }
        DB::statement('ALTER TABLE customer_request_items DROP CHECK cri_prices_check, DROP COLUMN suggested_price, DROP COLUMN negotiated_price');
    }
};
