<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->restrictOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->json('accreditation_profile')->nullable();
            $table->json('document_defaults')->nullable();
            // Add logo_file_id together with its composite FK in DEV-007.
            $table->timestamps(6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_settings');
    }
};
