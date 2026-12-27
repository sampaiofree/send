<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->foreignId('cancelled_by_membership_id')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->foreign(['tenant_id', 'cancelled_by_membership_id'], 'proposal_cancel_member_fk')
                ->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE proposals ADD CONSTRAINT proposal_cancellation_check CHECK (
            (cancelled_at IS NULL AND cancelled_by_membership_id IS NULL AND cancellation_reason IS NULL)
            OR (cancelled_at IS NOT NULL AND cancelled_by_membership_id IS NOT NULL AND cancellation_reason IS NOT NULL
                AND CHAR_LENGTH(TRIM(cancellation_reason)) BETWEEN 1 AND 2000)
        )');
    }

    public function down(): void
    {
        if (DB::table('proposals')->whereNotNull('cancelled_at')->exists()) {
            throw new RuntimeException('Preserve o histórico de cancelamento das propostas.');
        }

        DB::statement('ALTER TABLE proposals DROP CHECK proposal_cancellation_check');
        Schema::table('proposals', function (Blueprint $table) {
            $table->dropForeign('proposal_cancel_member_fk');
            $table->dropColumn(['cancelled_at', 'cancelled_by_membership_id', 'cancellation_reason']);
        });
    }
};
