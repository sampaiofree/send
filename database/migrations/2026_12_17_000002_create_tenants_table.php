<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('legal_name');
            $table->string('trade_name')->nullable();
            $table->string('tax_id', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->json('address')->nullable();
            $table->string('timezone', 64);
            $table->string('status', 32)->collation('utf8mb4_0900_as_cs')->default('active')->index();
            $table->timestamps(6);
        });

        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_status_check CHECK (status IN ('active', 'inactive'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
