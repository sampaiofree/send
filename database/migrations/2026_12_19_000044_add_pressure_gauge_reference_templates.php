<?php

use App\Services\Certificates\PressureGaugeTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['non_accredited' => [5, 6], 'accredited' => [1, 2]] as $classification => $versions) {
            foreach ($versions as $version) {
                DB::table('certificate_template_versions')->insert([
                    'template_key' => PressureGaugeTemplate::keyForClassification($classification), 'version_no' => $version,
                    'name' => $classification === 'accredited' ? 'Manômetro acreditado' : PressureGaugeTemplate::NAME,
                    'document_kind' => 'certificate', 'classification' => $classification,
                    'renderer_key' => PressureGaugeTemplate::REFERENCE_RENDERER,
                    'field_schema' => json_encode(PressureGaugeTemplate::schema(true), JSON_THROW_ON_ERROR),
                    'renderer_checksum' => hash_file('sha256', resource_path('views/pdf/pressure-gauge-reference-v1.blade.php')),
                    'active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        DB::statement("ALTER TABLE certificate_revisions DROP CHECK cert_revision_publication_check, ADD CONSTRAINT cert_revision_publication_check CHECK (
            revision_no=0 AND generation_mode='native' AND classification IN ('non_accredited','accredited')
            AND ((public_token IS NULL AND verification_url IS NULL) OR (public_token IS NOT NULL AND verification_url IS NOT NULL))
            AND (
                (status='draft' AND candidate_file_id IS NULL AND checked_event_id IS NULL AND approved_event_id IS NULL)
                OR (status IN ('awaiting_approval','returned') AND candidate_file_id IS NOT NULL AND approved_event_id IS NULL)
                OR (status IN ('approved','published') AND candidate_file_id IS NOT NULL AND checked_event_id IS NOT NULL AND approved_event_id IS NOT NULL)
            )
            AND ((status='published' AND public_token IS NOT NULL AND final_pdf_file_id IS NOT NULL AND pdf_sha256 IS NOT NULL AND published_at IS NOT NULL AND published_by_membership_id IS NOT NULL)
                OR (status<>'published' AND final_pdf_file_id IS NULL AND pdf_sha256 IS NULL AND published_at IS NULL AND published_by_membership_id IS NULL))
        )");
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve as versões dos modelos e o histórico documental.');
    }
};
