<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discrepancy_events', function (Blueprint $table) {
            $table->boolean('requires_commercial_acceptance')->default(false)->after('requires_revision');
        });
    }

    public function down(): void
    {
        throw_if(DB::table('discrepancy_events')->exists(), RuntimeException::class, 'Commercial acceptance decisions must be preserved.');
        Schema::table('discrepancy_events', fn (Blueprint $table) => $table->dropColumn('requires_commercial_acceptance'));
    }
};
