<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_item_assets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('asset_id');
            $table->string('item_type', 64);
            $table->unsignedBigInteger('item_id');
            $table->string('origin', 100);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('created_at');
            $table->foreignId('removed_by')->nullable()->constrained('users');
            $table->timestamp('removed_at')->nullable();
            $table->boolean('active')->nullable()->default(true);
            $table->unique(['tenant_id', 'item_type', 'item_id', 'asset_id', 'active'], 'service_item_asset_unique');
            $table->foreign(['tenant_id', 'customer_id', 'asset_id'])->references(['tenant_id', 'customer_id', 'id'])->on('assets');
        });
    }
};
