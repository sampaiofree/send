<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedBigInteger('owner_membership_id')->nullable();
            $table->foreign(['id', 'owner_membership_id'], 'tenant_owner_membership_fk')
                ->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve a titularidade. Consulte o procedimento de reversão em docs/evidencias/Equipe-e-perfis.');
    }
};
