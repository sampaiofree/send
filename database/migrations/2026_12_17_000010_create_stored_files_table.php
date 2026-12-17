<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stored_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            // Customer FK and client-facing uploads arrive with DEV-009.
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->uuid('identifier')->unique();
            $table->string('purpose', 32);
            $table->string('disk', 64);
            $table->string('storage_key', 512);
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('status', 32);
            $table->unsignedBigInteger('uploaded_by_membership_id')->nullable();
            $table->dateTime('created_at', 6);
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'customer_id', 'id'], 'files_customer_identity_uq');
            $table->unique(['disk', 'storage_key']);
            $table->index(['tenant_id', 'customer_id', 'status']);
            $table->index(['tenant_id', 'sha256']);
            $table->foreign(['tenant_id', 'uploaded_by_membership_id'], 'files_uploader_fk')
                ->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE stored_files ADD CONSTRAINT files_status_check CHECK (status IN ('pending_scan','ready','rejected','quarantined'))");
        DB::statement("ALTER TABLE stored_files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence'))");
        DB::statement('ALTER TABLE stored_files ADD CONSTRAINT files_customer_deferred_check CHECK (customer_id IS NULL)');

        foreach (['tenant_settings' => 'logo_file_id', 'technical_authorizations' => 'evidence_file_id'] as $table => $column) {
            Schema::table($table, function (Blueprint $blueprint) use ($column, $table) {
                $blueprint->unsignedBigInteger($column)->nullable();
                $blueprint->foreign(['tenant_id', $column], $table.'_file_fk')
                    ->references(['tenant_id', 'id'])->on('stored_files')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['tenant_settings' => 'logo_file_id', 'technical_authorizations' => 'evidence_file_id'] as $table => $column) {
            Schema::table($table, function (Blueprint $blueprint) use ($column, $table) {
                $blueprint->dropForeign($table.'_file_fk');
                $blueprint->dropColumn($column);
            });
        }
        Schema::dropIfExists('stored_files');
    }
};
