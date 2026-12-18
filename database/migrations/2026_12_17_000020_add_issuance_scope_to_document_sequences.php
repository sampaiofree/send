<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Existing keys are opaque. Only an explicit choice may enable automatic allocation.
        DB::statement("ALTER TABLE document_sequences
            ADD issuance_scope VARCHAR(32) NULL,
            ADD CONSTRAINT document_sequences_issuance_uq UNIQUE (tenant_id, document_type, issuance_scope),
            ADD CONSTRAINT document_sequences_issuance_check CHECK (
                issuance_scope IS NULL OR issuance_scope = 'default'
                OR (document_type = 'certificate' AND issuance_scope IN ('accredited', 'non_accredited'))
            )");
    }

    public function down(): void
    {
        throw_if(DB::table('document_sequences')->whereNotNull('issuance_scope')->exists(), RuntimeException::class, 'Há sequências configuradas para emissão.');
        DB::statement('ALTER TABLE document_sequences DROP CHECK document_sequences_issuance_check,
            DROP INDEX document_sequences_issuance_uq, DROP COLUMN issuance_scope');
    }
};
