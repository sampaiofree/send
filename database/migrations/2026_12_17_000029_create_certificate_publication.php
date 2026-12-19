<?php

use App\Services\Certificates\PressureGaugeTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('certificate_template_versions')->insert([
            'template_key' => 'pressure_gauge_non_accredited', 'version_no' => 2,
            'name' => 'Manômetro não acreditado', 'document_kind' => 'certificate', 'classification' => 'non_accredited',
            'renderer_key' => 'pdf.pressure-gauge-non-accredited-v2',
            'field_schema' => json_encode(['fields' => PressureGaugeTemplate::SCHEMA, 'standards' => PressureGaugeTemplate::STANDARD_FIELDS, 'rows' => PressureGaugeTemplate::RESULT_FIELDS], JSON_THROW_ON_ERROR),
            'renderer_checksum' => hash_file('sha256', resource_path('views/pdf/pressure-gauge-non-accredited-v2.blade.php')),
            'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::statement("ALTER TABLE stored_files DROP CHECK files_purpose_check, ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('company_logo','technical_evidence','demo_pdf','execution_attachment','custody_evidence','certificate_candidate','certificate_final'))");
        DB::statement("ALTER TABLE stored_files ADD CONSTRAINT files_final_customer_check CHECK (purpose<>'certificate_final' OR customer_id IS NOT NULL)");
        DB::statement("ALTER TABLE certificate_revision_files DROP CHECK cert_file_candidate_check, ADD CONSTRAINT cert_file_purpose_check CHECK (purpose IN ('candidate_pdf','final_pdf'))");
        DB::statement("ALTER TABLE certificate_review_events DROP CHECK cert_review_event_check, ADD CONSTRAINT cert_review_event_check CHECK (
            event_type IN ('submitted','checked','returned','approved','approval_invalidated','published')
            AND ((event_type='approved' AND technical_authorization_id IS NOT NULL AND authorization_snapshot IS NOT NULL) OR (event_type<>'approved' AND technical_authorization_id IS NULL AND authorization_snapshot IS NULL))
            AND ((event_type='submitted' AND content_snapshot IS NOT NULL) OR (event_type<>'submitted' AND content_snapshot IS NULL))
            AND (event_type NOT IN ('returned','approval_invalidated') OR (reason IS NOT NULL AND CHAR_LENGTH(TRIM(reason))>0))
        )");
        DB::statement("ALTER TABLE certificates DROP CHECK cert_draft_kind_check, ADD CONSTRAINT cert_kind_check CHECK (document_kind='certificate')");
        Schema::table('certificate_revisions', function (Blueprint $table) {
            $table->uuid('public_token')->nullable()->unique('cert_public_token_uq');
            $table->string('verification_url', 512)->nullable();
            $table->foreignId('final_pdf_file_id')->nullable();
            $table->char('pdf_sha256', 64)->nullable();
            $table->dateTime('published_at', 6)->nullable();
            $table->foreignId('published_by_membership_id')->nullable();
            $table->unsignedBigInteger('published_certificate_id')->nullable()->storedAs("CASE WHEN status='published' THEN certificate_id ELSE NULL END");
            $table->unique(['tenant_id', 'published_certificate_id'], 'cert_single_published_uq');
            $table->unique(['tenant_id', 'customer_id', 'execution_item_id', 'id'], 'cert_revision_item_uq');
            $table->unique(['tenant_id', 'customer_id', 'certificate_id', 'id'], 'cert_revision_cert_uq');
            $table->foreign(['tenant_id', 'customer_id', 'id', 'final_pdf_file_id'], 'cert_final_link_fk')->references(['tenant_id', 'customer_id', 'certificate_revision_id', 'stored_file_id'])->on('certificate_revision_files')->restrictOnDelete();
            $table->foreign(['tenant_id', 'published_by_membership_id'], 'cert_publisher_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });
        Schema::table('certificates', function (Blueprint $table) {
            $table->foreignId('current_published_revision_id')->nullable();
            $table->foreign(['tenant_id', 'customer_id', 'id', 'current_published_revision_id'], 'cert_current_published_fk')->references(['tenant_id', 'customer_id', 'certificate_id', 'id'])->on('certificate_revisions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE certificate_revisions DROP CHECK cert_revision_review_check, ADD CONSTRAINT cert_revision_publication_check CHECK (
            revision_no=0 AND generation_mode='native' AND classification='non_accredited'
            AND ((public_token IS NULL AND verification_url IS NULL) OR (public_token IS NOT NULL AND verification_url IS NOT NULL))
            AND (
                (status='draft' AND candidate_file_id IS NULL AND checked_event_id IS NULL AND approved_event_id IS NULL)
                OR (status IN ('awaiting_approval','returned') AND candidate_file_id IS NOT NULL AND approved_event_id IS NULL)
                OR (status IN ('approved','published') AND candidate_file_id IS NOT NULL AND checked_event_id IS NOT NULL AND approved_event_id IS NOT NULL)
            )
            AND ((status='published' AND public_token IS NOT NULL AND final_pdf_file_id IS NOT NULL AND pdf_sha256 IS NOT NULL AND published_at IS NOT NULL AND published_by_membership_id IS NOT NULL)
                OR (status<>'published' AND final_pdf_file_id IS NULL AND pdf_sha256 IS NULL AND published_at IS NULL AND published_by_membership_id IS NULL))
        )");
        Schema::create('certificate_publication_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id');
            $table->foreignId('certificate_revision_id');
            $table->foreignId('candidate_file_id');
            $table->foreignId('approved_event_id');
            $table->foreignId('requested_by_membership_id');
            $table->uuid('request_key');
            $table->string('status', 16);
            $table->text('failure_message')->nullable();
            $table->dateTime('completed_at', 6)->nullable();
            $table->timestamps(6);
            $table->unique(['tenant_id', 'certificate_revision_id', 'approved_event_id'], 'cert_publication_request_uq');
            $table->unique(['tenant_id', 'request_key'], 'cert_publication_key_uq');
            $table->foreign(['tenant_id', 'customer_id', 'certificate_revision_id', 'candidate_file_id', 'approved_event_id'], 'cert_request_approval_fk')->references(['tenant_id', 'customer_id', 'certificate_revision_id', 'candidate_file_id', 'id'])->on('certificate_review_events')->restrictOnDelete();
            $table->foreign(['tenant_id', 'requested_by_membership_id'], 'cert_request_actor_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE certificate_publication_requests ADD CONSTRAINT cert_request_status_check CHECK (status IN ('queued','failed','completed') AND ((status='completed' AND completed_at IS NOT NULL) OR (status<>'completed' AND completed_at IS NULL)))");

        Schema::table('service_execution_items', fn (Blueprint $table) => $table->unique(['tenant_id', 'customer_id', 'asset_id', 'service_id', 'id'], 'due_exec_context_uq'));
        Schema::create('service_due_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id');
            $table->foreignId('execution_item_id');
            $table->foreignId('asset_id');
            $table->foreignId('service_id');
            $table->foreignId('certificate_revision_id');
            $table->date('next_due_date')->nullable();
            $table->string('source', 32)->nullable();
            $table->unsignedInteger('recurrence_value')->nullable();
            $table->string('recurrence_unit', 16)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('confirmed_by_membership_id');
            $table->dateTime('confirmed_at', 6);
            $table->unique(['tenant_id', 'certificate_revision_id'], 'due_document_uq');
            $table->index(['tenant_id', 'asset_id', 'service_id', 'execution_item_id'], 'due_item_idx');
            $table->index(['tenant_id', 'customer_id', 'next_due_date'], 'due_customer_date_idx');
            $table->foreign(['tenant_id', 'customer_id', 'asset_id', 'service_id', 'execution_item_id'], 'due_exec_fk')->references(['tenant_id', 'customer_id', 'asset_id', 'service_id', 'id'])->on('service_execution_items')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id', 'execution_item_id', 'certificate_revision_id'], 'due_revision_fk')->references(['tenant_id', 'customer_id', 'execution_item_id', 'id'])->on('certificate_revisions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'confirmed_by_membership_id'], 'due_confirmed_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('A reversão da etapa documental exige preservação explícita do histórico, da numeração e dos arquivos.');
    }
};
