<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('state_registration', 20)->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve a inscrição estadual das empresas.');
    }
};
