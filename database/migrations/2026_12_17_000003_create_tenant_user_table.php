<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 32)->collation('utf8mb4_0900_as_cs')->default('active');
            $table->dateTime('joined_at', 6);
            $table->dateTime('disabled_at', 6)->nullable();
            $table->timestamps(6);

            $table->unique(['tenant_id', 'user_id']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['user_id', 'status']);
        });

        DB::statement("ALTER TABLE tenant_user ADD CONSTRAINT tenant_user_status_check CHECK (status IN ('active', 'inactive'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_user');
    }
};
