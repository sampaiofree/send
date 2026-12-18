<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE document_sequences
            ADD issuance_paused BOOLEAN NOT NULL DEFAULT FALSE,
            ADD CONSTRAINT document_sequences_pause_check CHECK (
                issuance_paused = 0 OR (issuance_paused = 1 AND document_type = 'certificate' AND issuance_scope IS NOT NULL)
            )");
    }

    public function down(): void
    {
        throw_if(DB::table('document_sequences')->where('issuance_paused', true)->exists(), RuntimeException::class, 'Há sequências de certificados preservadas para outro modo.');
        DB::statement('ALTER TABLE document_sequences DROP CHECK document_sequences_pause_check, DROP COLUMN issuance_paused');
    }
};
