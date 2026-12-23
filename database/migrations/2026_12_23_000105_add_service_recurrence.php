<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->unsignedSmallInteger('recurrence_value')->nullable();
            $table->enum('recurrence_unit', ['days', 'months', 'years'])->nullable();
            $table->enum('recurrence_source', ['customer', 'procedure', 'technical'])->nullable();
        });
        DB::statement('ALTER TABLE services ADD CONSTRAINT services_recurrence_complete CHECK (
            (recurrence_value IS NULL AND recurrence_unit IS NULL AND recurrence_source IS NULL)
            OR (recurrence_value IS NOT NULL AND recurrence_value BETWEEN 1 AND 9999
                AND recurrence_unit IS NOT NULL AND recurrence_source IS NOT NULL)
        )');
    }

    public function down(): void
    {
        if (DB::table('services')->whereNotNull('recurrence_value')->exists()) {
            throw new RuntimeException('Preserve a periodicidade dos serviços antes de reverter a migração.');
        }
        DB::statement('ALTER TABLE services DROP CHECK services_recurrence_complete');
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn(['recurrence_value', 'recurrence_unit', 'recurrence_source']));
    }
};
