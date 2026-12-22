<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_cases', function (Blueprint $table) {
            $table->unsignedBigInteger('internal_assignee_id')->nullable();
            $table->date('internal_delivery_date')->nullable();
            $table->foreign(['tenant_id', 'internal_assignee_id'], 'case_internal_assignee_fk')
                ->references(['tenant_id', 'id'])->on('tenant_user');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve o histórico de acompanhamento interno dos atendimentos.');
    }
};
