<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('execution_discrepancies', function (Blueprint $t) {
            $t->boolean('commercial_addition')->default(false);
            $t->unique(['tenant_id', 'id'], 'notice_origin');
        });
        Schema::create('execution_notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id');
            $t->foreignId('discrepancy_id');
            $t->foreignId('membership_id');
            $t->timestamp('delivered_at');
            $t->timestamp('read_at')->nullable();
            $t->unique(['discrepancy_id', 'membership_id']);
            $t->foreign(['tenant_id', 'membership_id'])->references(['tenant_id', 'id'])->on('tenant_user');
            $t->foreign(['tenant_id', 'discrepancy_id'])->references(['tenant_id', 'id'])->on('execution_discrepancies');
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve o histórico comercial com migração corretiva.');
    }
};
