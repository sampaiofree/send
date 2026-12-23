<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_request_items', function (Blueprint $table) {
            $table->foreignId('customer_location_id')->nullable();
            $table->foreign(['tenant_id', 'customer_id', 'customer_location_id'], 'cri_location_fk')
                ->references(['tenant_id', 'customer_id', 'id'])->on('customer_locations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw_if(DB::table('customer_request_items')->whereNotNull('customer_location_id')->exists(),
            RuntimeException::class, 'Há itens com local solicitado. Preserve os vínculos.');

        Schema::table('customer_request_items', function (Blueprint $table) {
            $table->dropForeign('cri_location_fk');
            $table->dropColumn('customer_location_id');
        });
    }
};
