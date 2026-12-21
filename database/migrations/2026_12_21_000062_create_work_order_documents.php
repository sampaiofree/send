<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE stored_files DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence','demo_pdf','execution_attachment','custody_evidence','certificate_candidate','certificate_final','discrepancy_evidence','proposal_pdf','proposal_decision_evidence','certificate_source','customer_request_attachment','work_order_pdf')),
            ADD CONSTRAINT files_order_pdf_check CHECK(purpose <> 'work_order_pdf' OR (customer_id IS NOT NULL AND mime_type='application/pdf'))");
        Schema::create('work_order_documents', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('work_order_revision_id');
            $t->unsignedBigInteger('stored_file_id')->nullable();
            $t->char('snapshot_hash', 64);
            $t->char('template_hash', 64);
            $t->string('template', 64);
            $t->timestamps(6);
            foreach (['work_order_revision_id' => 'work_order_revisions', 'stored_file_id' => 'stored_files'] as $key => $table) {
                $t->unique(['tenant_id', $key], 'wod_'.$key.'_uq');
                $t->foreign(['tenant_id', 'customer_id', $key], 'wod_'.$key.'_fk')->references(['tenant_id', 'customer_id', 'id'])->on($table);
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve os arquivos das revisões liberadas.');
    }
};
