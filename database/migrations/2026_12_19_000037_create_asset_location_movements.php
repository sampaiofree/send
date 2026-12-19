<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_location_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->foreignId('customer_id');
            $table->foreignId('asset_id');
            $table->foreignId('actor_membership_id');
            $table->json('previous_location');
            $table->json('new_location');
            $table->text('reason')->nullable();
            $table->dateTime('occurred_at', 6);
            $table->foreign(['tenant_id', 'customer_id', 'asset_id'], 'asset_movement_asset_fk')->references(['tenant_id', 'customer_id', 'id'])->on('assets')->restrictOnDelete();
            $table->foreign(['tenant_id', 'actor_membership_id'], 'asset_movement_actor_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
            $table->index(['tenant_id', 'asset_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('O histórico de movimentações deve ser preservado.');
    }
};
