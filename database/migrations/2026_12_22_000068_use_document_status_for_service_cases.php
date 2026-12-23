<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE customer_requests DROP CHECK cr_status_check, ADD CONSTRAINT cr_status_check CHECK (
            (status IN ('draft','completed','awaiting_proposal','converted','linked') AND cancellation_reason IS NULL)
            OR (status='cancelled' AND cancellation_reason IS NOT NULL AND CHAR_LENGTH(TRIM(cancellation_reason))>0))");
        // Preserve previous closures without assigning a lifecycle to new cases.
        DB::statement("ALTER TABLE service_cases DROP CHECK case_status_check,
            CHANGE status legacy_status VARCHAR(16) NULL DEFAULT NULL,
            ADD CONSTRAINT case_legacy_closure_check CHECK (
              (COALESCE(legacy_status,'open')='open' AND closed_at IS NULL AND closed_by_membership_id IS NULL AND closure_reason IS NULL)
              OR (legacy_status IS NOT NULL AND legacy_status='completed' AND closed_at IS NOT NULL AND closed_by_membership_id IS NOT NULL)
              OR (legacy_status IS NOT NULL AND legacy_status='cancelled' AND closed_at IS NOT NULL AND closure_reason IS NOT NULL AND CHAR_LENGTH(TRIM(closure_reason))>0))");
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve as solicitações concluídas e o histórico dos atendimentos.');
    }
};
