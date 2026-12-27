<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Keep existing grants limited to the services for which they were issued.
        DB::statement("ALTER TABLE tenants
            ADD certificate_approval_mode VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'service',
            ADD certificate_approval_version BIGINT UNSIGNED NOT NULL DEFAULT 1,
            ADD CONSTRAINT tenant_approval_mode_check CHECK (
                BINARY certificate_approval_mode IN ('service', 'profile') AND certificate_approval_version > 0
            )");
        DB::statement("ALTER TABLE tenants ALTER COLUMN certificate_approval_mode SET DEFAULT 'profile'");
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve o critério de aprovação e o histórico das empresas.');
    }
};
