<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The actual quantity may be the cumulative sum of multiple occurrences.
        Schema::table('execution_discrepancies', function (Blueprint $table): void {
            $table->decimal('actual_quantity', 32, 3)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('execution_discrepancies')->where('actual_quantity', '>', '999999999.999')
            ->orWhere('actual_quantity', '<', '-999999999.999')->exists()) {
            throw new RuntimeException('Cumulative quantities exceed the previous column capacity.');
        }

        Schema::table('execution_discrepancies', function (Blueprint $table): void {
            $table->decimal('actual_quantity', 12, 3)->nullable()->change();
        });
    }
};
