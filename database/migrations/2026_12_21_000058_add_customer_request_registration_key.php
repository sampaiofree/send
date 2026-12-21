<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_requests', function (Blueprint $table) {
            $table->uuid('registration_key')->nullable();
            $table->unique(['tenant_id', 'registration_key'], 'cr_registration_uq');
        });
    }

    public function down(): void
    {
        if (DB::table('customer_requests')->whereNotNull('registration_key')->exists()) {
            throw new RuntimeException('Preserve as chaves das solicitações registradas.');
        }
        Schema::table('customer_requests', function (Blueprint $table) {
            $table->dropUnique('cr_registration_uq');
            $table->dropColumn('registration_key');
        });
    }
};
