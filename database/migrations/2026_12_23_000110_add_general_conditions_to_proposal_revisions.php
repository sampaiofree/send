<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposal_revisions', function (Blueprint $table) {
            $table->text('general_conditions')->nullable();
        });

        // Freeze the text previously displayed live on drafts. Issued documents use their own snapshots.
        DB::statement(<<<'SQL'
            UPDATE proposal_revisions AS r
            JOIN tenant_settings AS s ON s.tenant_id = r.tenant_id
            SET r.general_conditions = JSON_UNQUOTE(JSON_EXTRACT(s.document_defaults, '$.conditions'))
            WHERE r.status = 'draft' AND r.general_conditions IS NULL
              AND JSON_TYPE(JSON_EXTRACT(s.document_defaults, '$.conditions')) = 'STRING'
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve as condições gerais de cada revisão de proposta.');
    }
};
