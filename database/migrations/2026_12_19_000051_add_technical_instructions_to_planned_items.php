<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['proposal_items', 'work_order_revision_items'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->text('technical_instructions')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['work_order_revision_items', 'proposal_items'] as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('technical_instructions'));
        }
    }
};
