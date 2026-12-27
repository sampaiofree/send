<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            // A null start date preserves the existing companies' workflow.
            $table->timestamp('setup_required_since')->nullable();
            $table->timestamp('numbering_confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['setup_required_since', 'numbering_confirmed_at']);
        });
    }
};
