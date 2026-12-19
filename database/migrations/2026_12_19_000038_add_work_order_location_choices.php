<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_order_revisions', function (Blueprint $table) {
            $table->string('default_location_kind', 24)->nullable();
            $table->string('default_location_name', 255)->nullable();
        });
        Schema::table('work_order_revision_items', function (Blueprint $table) {
            $table->string('location_kind', 24)->nullable();
            $table->string('location_name', 255)->nullable();
        });
        DB::statement("ALTER TABLE work_order_revisions ADD CONSTRAINT wo_location_kind_check CHECK (default_location_kind IS NULL OR (default_location_kind='customer_location' AND default_location_id IS NOT NULL AND default_location_name IS NULL) OR (default_location_kind='own_laboratory' AND default_location_id IS NULL AND default_location_name IS NULL) OR (default_location_kind='other' AND default_location_id IS NULL AND default_location_name IS NOT NULL))");
        DB::statement("ALTER TABLE work_order_revision_items ADD CONSTRAINT woi_location_kind_check CHECK (location_kind IS NULL OR (location_kind='customer_location' AND customer_location_id IS NOT NULL AND location_name IS NULL) OR (location_kind IN ('inherit','own_laboratory') AND customer_location_id IS NULL AND location_name IS NULL) OR (location_kind='other' AND customer_location_id IS NULL AND location_name IS NOT NULL))");
    }

    public function down(): void
    {
        throw new RuntimeException('Os locais de planejamento integram revisões históricas.');
    }
};
