<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_download_batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('portal_link_id');
            $table->unsignedBigInteger('access_version');
            $table->uuid('identifier')->unique();
            $table->json('manifest');
            $table->string('disk', 20);
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('created_at');
            $table->foreign(['tenant_id', 'customer_id', 'portal_link_id'], 'portal_batch_link_fk')->references(['tenant_id', 'customer_id', 'id'])->on('customer_portal_users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_download_batches');
    }
};
