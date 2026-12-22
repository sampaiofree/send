<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_cases', function (Blueprint $table) {
            $table->string('status', 16)->default('open');
            $table->dateTime('closed_at', 6)->nullable();
            $table->unsignedBigInteger('closed_by_membership_id')->nullable();
            $table->text('closure_reason')->nullable();
            $table->index(['tenant_id', 'status', 'id']);
            $table->foreign(['tenant_id', 'closed_by_membership_id'], 'case_closer_fk')->references(['tenant_id', 'id'])->on('tenant_user');
        });

        // A completed order alone never closes a case. Preserve earlier standalone cancellations
        // without assigning the cancellation to the person who opened the request.
        DB::statement("UPDATE service_cases c JOIN customer_requests r ON r.tenant_id=c.tenant_id
            AND r.customer_id=c.customer_id AND r.id=c.customer_request_id
            SET c.status='cancelled', c.closed_at=r.updated_at, c.closure_reason=r.cancellation_reason
            WHERE r.status='cancelled' AND c.proposal_id IS NULL AND c.work_order_id IS NULL");

        DB::statement("ALTER TABLE service_cases ADD CONSTRAINT case_status_check CHECK (
            (status='open' AND closed_at IS NULL AND closed_by_membership_id IS NULL AND closure_reason IS NULL)
            OR (status='completed' AND closed_at IS NOT NULL AND closed_by_membership_id IS NOT NULL)
            OR (status='cancelled' AND closed_at IS NOT NULL AND closure_reason IS NOT NULL AND CHAR_LENGTH(TRIM(closure_reason))>0))");
        foreach (['service_cases.complete', 'service_cases.cancel'] as $key) {
            DB::table('permissions')->insertOrIgnore(['key' => $key]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve o histórico de encerramento dos atendimentos.');
    }
};
