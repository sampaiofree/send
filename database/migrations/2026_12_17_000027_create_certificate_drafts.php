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
        Schema::create('certificate_template_versions', function (Blueprint $table) {
            $table->id();
            $table->string('template_key', 100);
            $table->unsignedInteger('version_no');
            $table->string('name', 160);
            $table->string('document_kind', 32);
            $table->string('classification', 32);
            $table->string('renderer_key', 120);
            $table->json('field_schema');
            $table->char('renderer_checksum', 64);
            $table->boolean('active')->default(true);
            $table->timestamps(6);
            $table->unique(['template_key', 'version_no'], 'cert_template_version_uq');
            $table->unique(['id', 'classification'], 'cert_template_class_uq');
        });
        DB::table('certificate_template_versions')->insert([
            'template_key' => 'pressure_gauge_non_accredited', 'version_no' => 1,
            'name' => 'Manômetro não acreditado', 'document_kind' => 'certificate', 'classification' => 'non_accredited',
            'renderer_key' => 'pdf.pressure-gauge-non-accredited-v1',
            'field_schema' => json_encode(['fields' => PressureGaugeTemplate::SCHEMA, 'standards' => PressureGaugeTemplate::STANDARD_FIELDS, 'rows' => PressureGaugeTemplate::RESULT_FIELDS], JSON_THROW_ON_ERROR),
            'renderer_checksum' => hash_file('sha256', resource_path('views/pdf/pressure-gauge-non-accredited-v1.blade.php')),
            'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id');
            $table->foreignId('execution_item_id');
            $table->string('document_kind', 32);
            $table->foreignId('document_number_id')->nullable();
            $table->foreignId('created_by_membership_id');
            $table->timestamps(6);
            $table->unique(['tenant_id', 'customer_id', 'execution_item_id', 'id'], 'cert_item_identity_uq');
            $table->unique(['tenant_id', 'document_number_id'], 'cert_number_uq');
            $table->index(['tenant_id', 'execution_item_id', 'document_kind'], 'cert_item_kind_idx');
            $table->foreign(['tenant_id', 'customer_id', 'execution_item_id'], 'cert_item_fk')->references(['tenant_id', 'customer_id', 'id'])->on('service_execution_items')->restrictOnDelete();
            $table->foreign(['tenant_id', 'document_number_id', 'document_kind'], 'cert_number_fk')->references(['tenant_id', 'id', 'document_type'])->on('document_numbers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'created_by_membership_id'], 'cert_creator_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE certificates ADD CONSTRAINT cert_draft_kind_check CHECK (document_kind='certificate' AND document_number_id IS NULL)");

        Schema::create('certificate_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id');
            $table->foreignId('execution_item_id');
            $table->foreignId('certificate_id');
            $table->unsignedInteger('revision_no');
            $table->string('status', 32);
            $table->string('generation_mode', 16);
            $table->string('classification', 32);
            $table->foreignId('template_version_id');
            $table->foreignId('technical_record_id')->nullable();
            foreach (['issuer_snapshot', 'customer_snapshot', 'asset_snapshot', 'service_snapshot', 'technical_snapshot'] as $snapshot) {
                $table->json($snapshot);
            }
            $table->date('performed_on');
            $table->date('issue_date')->nullable();
            $table->date('next_due_date')->nullable();
            $table->string('due_date_source', 32)->nullable();
            $table->unsignedInteger('recurrence_value')->nullable();
            $table->string('recurrence_unit', 16)->nullable();
            $table->text('due_date_notes')->nullable();
            $table->char('content_hash', 64);
            $table->foreignId('created_by_membership_id');
            $table->timestamps(6);
            $table->unique(['tenant_id', 'certificate_id', 'revision_no'], 'cert_revision_no_uq');
            $table->unique(['tenant_id', 'customer_id', 'id'], 'cert_revision_customer_uq');
            $table->index(['tenant_id', 'customer_id', 'status'], 'cert_revision_status_idx');
            $table->index(['tenant_id', 'customer_id', 'next_due_date'], 'cert_revision_due_idx');
            $table->foreign(['tenant_id', 'customer_id', 'execution_item_id', 'certificate_id'], 'cert_revision_identity_fk')->references(['tenant_id', 'customer_id', 'execution_item_id', 'id'])->on('certificates')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id', 'execution_item_id', 'technical_record_id'], 'cert_revision_technical_fk')->references(['tenant_id', 'customer_id', 'execution_item_id', 'id'])->on('technical_records')->restrictOnDelete();
            $table->foreign(['template_version_id', 'classification'], 'cert_revision_template_fk')->references(['id', 'classification'])->on('certificate_template_versions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'created_by_membership_id'], 'cert_revision_creator_fk')->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE certificate_revisions ADD CONSTRAINT cert_revision_draft_check CHECK (status='draft' AND revision_no=0 AND generation_mode='native' AND classification='non_accredited')");
        DB::statement("ALTER TABLE certificate_revisions ADD CONSTRAINT cert_revision_dates_check CHECK (
            (issue_date IS NULL OR issue_date>=performed_on) AND (next_due_date IS NULL OR next_due_date>=performed_on)
            AND (due_date_source IS NULL OR due_date_source IN ('customer','procedure','technical'))
            AND (next_due_date IS NULL OR due_date_source IS NOT NULL)
            AND ((recurrence_value IS NULL AND recurrence_unit IS NULL) OR
            (recurrence_value IS NOT NULL AND recurrence_value>0 AND recurrence_unit IS NOT NULL AND recurrence_unit IN ('days','months','years') AND due_date_source IS NOT NULL))
        )");
    }

    public function down(): void
    {
        throw_if(DB::table('certificate_revisions')->exists() || DB::table('certificates')->exists(), RuntimeException::class, 'Preserve o histórico documental antes da reversão.');
        Schema::drop('certificate_revisions');
        Schema::drop('certificates');
        Schema::drop('certificate_template_versions');
    }
};
