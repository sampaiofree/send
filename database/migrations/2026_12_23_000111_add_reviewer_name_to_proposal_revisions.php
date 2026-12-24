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
            $table->string('reviewer_name', 255)->nullable();
        });

        DB::statement(<<<'SQL'
            UPDATE proposal_revisions AS r
            JOIN tenant_user AS m ON m.tenant_id = r.tenant_id AND m.id = r.created_by_membership_id
            JOIN users AS u ON u.id = m.user_id
            SET r.reviewer_name = u.name
            WHERE r.status = 'draft' AND r.reviewer_name IS NULL
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve o nome informado em cada revisão de proposta.');
    }
};
