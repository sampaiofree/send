<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('channel', 16)->collation('utf8mb4_0900_as_cs');
            $table->boolean('enabled')->default(false);
            $table->text('configuration');
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('last_test_at', 6)->nullable();
            $table->string('last_test_result', 16)->collation('utf8mb4_0900_as_cs')->nullable();
            $table->string('last_error_code', 40)->collation('utf8mb4_0900_as_cs')->nullable();
            $table->dateTime('verified_at', 6)->nullable();
            $table->timestamps(6);
            $table->unique(['tenant_id', 'channel']);
            $table->unique(['tenant_id', 'id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE tenant_integrations
            ADD CONSTRAINT integration_channel CHECK (channel IN ('smtp','chait')),
            ADD CONSTRAINT integration_values CHECK (version > 0 AND enabled IN (0,1)),
            ADD CONSTRAINT integration_result CHECK (
                (last_test_result IS NULL AND last_test_at IS NULL AND verified_at IS NULL AND last_error_code IS NULL)
                OR (enabled = 1 AND last_test_result IS NOT NULL AND last_test_at IS NOT NULL AND (
                    (last_test_result = 'success' AND verified_at IS NOT NULL AND verified_at = last_test_at AND last_error_code IS NULL)
                    OR (last_test_result = 'failure' AND verified_at IS NULL AND last_error_code IS NOT NULL
                        AND last_error_code IN ('auth_failed','tls_failed','destination_blocked','timeout','test_not_confirmed',
                            'connection_failed','webhook_unavailable','rate_limited','invalid_configuration'))
                ))
            )
        SQL);
    }

    public function down(): void
    {
        if (DB::table('tenant_integrations')->exists()) {
            throw new RuntimeException('Existem integrações cadastradas. Reversão bloqueada.');
        }

        Schema::drop('tenant_integrations');
    }
};
