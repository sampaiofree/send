<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stored_files', function (Blueprint $table) {
            $table->uuid('document_request_id')->nullable();
            $table->char('document_request_hash', 64)->nullable();
            $table->unique(['tenant_id', 'document_request_id'], 'files_document_request_uq');
        });

        DB::statement("ALTER TABLE stored_files DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence','demo_pdf'))");
        DB::statement("ALTER TABLE stored_files ADD CONSTRAINT files_demo_request_check CHECK ((purpose = 'demo_pdf' AND document_request_id IS NOT NULL AND document_request_hash IS NOT NULL AND mime_type = 'application/pdf') OR (purpose <> 'demo_pdf' AND document_request_id IS NULL AND document_request_hash IS NULL))");
    }

    public function down(): void
    {
        // The original constraint rejects rollback if demo records still exist.
        DB::statement("ALTER TABLE stored_files DROP CHECK files_demo_request_check, DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence'))");
        Schema::table('stored_files', function (Blueprint $table) {
            $table->dropUnique('files_document_request_uq');
            $table->dropColumn(['document_request_id', 'document_request_hash']);
        });
    }
};
