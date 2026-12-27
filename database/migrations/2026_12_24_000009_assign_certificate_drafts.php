<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificate_revisions', function (Blueprint $table) {
            $table->foreignId('drafter_membership_id')->nullable();
            $table->unsignedInteger('assignment_version')->default(0);
            $table->foreign(['tenant_id', 'drafter_membership_id'], 'cert_revision_drafter_fk')
                ->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });

        DB::table('certificate_revisions')->where('origin', 'internal')
            ->whereIn('status', ['draft', 'returned', 'awaiting_approval', 'approved'])
            ->update(['drafter_membership_id' => DB::raw('created_by_membership_id')]);
    }

    public function down(): void
    {
        Schema::table('certificate_revisions', function (Blueprint $table) {
            $table->dropForeign('cert_revision_drafter_fk');
            $table->dropColumn(['drafter_membership_id', 'assignment_version']);
        });
    }
};
