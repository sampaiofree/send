<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('technical_authorizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('tenant_user_id');
            $table->unsignedBigInteger('service_id');
            $table->string('classification', 32)->collation('utf8mb4_0900_as_cs');
            $table->date('valid_from');
            $table->date('valid_until')->nullable();
            $table->dateTime('revoked_at', 6)->nullable();
            $table->text('scope_notes')->nullable();
            $table->unsignedBigInteger('granted_by_membership_id');
            // evidence_file_id and its composite FK are added together in
            // DEV-007, once the private stored_files table exists.
            $table->timestamps(6);
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'tenant_user_id', 'service_id', 'classification', 'valid_from'], 'technical_auth_lookup');
            $table->foreign(['tenant_id', 'tenant_user_id'], 'technical_auth_membership_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
            $table->foreign(['tenant_id', 'service_id'], 'technical_auth_service_fk')->references(['tenant_id', 'id'])->on('services')->restrictOnDelete();
            $table->foreign(['tenant_id', 'granted_by_membership_id'], 'technical_auth_grantor_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE technical_authorizations ADD CONSTRAINT technical_auth_classification_check CHECK (classification IN ('accredited', 'non_accredited'))");
        DB::statement('ALTER TABLE technical_authorizations ADD CONSTRAINT technical_auth_dates_check CHECK (valid_until IS NULL OR valid_until >= valid_from)');
    }

    public function down(): void
    {
        Schema::dropIfExists('technical_authorizations');
    }
};
