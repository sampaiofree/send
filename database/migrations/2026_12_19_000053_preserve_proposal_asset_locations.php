<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE work_order_revision_items DROP CHECK woi_location_kind_check,
            ADD CONSTRAINT woi_planned_location_check CHECK (
                location_kind IS NULL
                OR (location_kind='customer_location' AND customer_location_id IS NOT NULL AND location_name IS NULL)
                OR (location_kind IN ('inherit','own_laboratory') AND customer_location_id IS NULL AND location_name IS NULL)
                OR (location_kind='asset_unlocated' AND asset_id IS NOT NULL AND planned_mode='field'
                    AND customer_location_id IS NULL AND location_name IS NULL)
                OR (location_kind='other' AND customer_location_id IS NULL AND location_name IS NOT NULL)
            )");
        Schema::table('proposal_items', function (Blueprint $table) {
            $table->char('asset_location_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve as localizações conferidas e os planejamentos históricos.');
    }
};
