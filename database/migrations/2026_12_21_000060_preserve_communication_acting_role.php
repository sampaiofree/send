<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('communication_batches', function (Blueprint $table) {
            // Historical selection: a deleted role must still deny retries, never turn into full access.
            $table->unsignedBigInteger('acting_role_id')->nullable();
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve o contexto de atuação das entregas pendentes.');
    }
};
