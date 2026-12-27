<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['service_cases', 'asset_custody_events'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->unique(['tenant_id', 'customer_id', 'id'], $table.'_receipt_context_uq'));
        }

        Schema::create('custody_receipts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('service_case_id');
            $t->unsignedBigInteger('stored_file_id')->nullable();
            $t->uuid('registration_key');
            $t->json('snapshot');
            $t->dateTime('issued_at', 6)->nullable();
            $t->timestamps(6);
            $t->unique(['tenant_id', 'registration_key']);
            $t->unique(['tenant_id', 'customer_id', 'id']);
            $t->unique(['tenant_id', 'stored_file_id']);
            $t->index(['tenant_id', 'service_case_id', 'issued_at']);
            $t->foreign(['tenant_id', 'customer_id', 'service_case_id'], 'custody_receipt_case_fk')
                ->references(['tenant_id', 'customer_id', 'id'])->on('service_cases')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'stored_file_id'], 'custody_receipt_file_fk')
                ->references(['tenant_id', 'customer_id', 'id'])->on('stored_files')->restrictOnDelete();
        });

        Schema::create('custody_receipt_entries', function (Blueprint $t) {
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('custody_receipt_id');
            $t->unsignedBigInteger('asset_custody_event_id');
            $t->primary(['tenant_id', 'asset_custody_event_id']);
            $t->foreign(['tenant_id', 'customer_id', 'custody_receipt_id'], 'custody_receipt_entry_receipt_fk')
                ->references(['tenant_id', 'customer_id', 'id'])->on('custody_receipts')->restrictOnDelete();
            $t->foreign(['tenant_id', 'customer_id', 'asset_custody_event_id'], 'custody_receipt_entry_event_fk')
                ->references(['tenant_id', 'customer_id', 'id'])->on('asset_custody_events')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE custody_receipts ADD CONSTRAINT custody_receipt_issued_check CHECK ((issued_at IS NULL) = (stored_file_id IS NULL))');
        DB::statement("ALTER TABLE stored_files DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence','demo_pdf','execution_attachment','custody_evidence','certificate_candidate','certificate_final','discrepancy_evidence','proposal_pdf','proposal_decision_evidence','certificate_source','customer_request_attachment','work_order_pdf','custody_receipt_pdf')),
            ADD CONSTRAINT files_custody_receipt_check CHECK (purpose <> 'custody_receipt_pdf' OR (customer_id IS NOT NULL AND mime_type = 'application/pdf'))");
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve os recibos de entrega e os arquivos emitidos.');
    }
};
