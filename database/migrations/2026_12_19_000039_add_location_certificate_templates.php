<?php

use App\Services\Certificates\PressureGaugeTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([3 => 'pdf.pressure-gauge-non-accredited-v3', 4 => 'pdf.pressure-gauge-non-accredited-v4'] as $version => $renderer) {
            DB::table('certificate_template_versions')->insert([
                'template_key' => 'pressure_gauge_non_accredited', 'version_no' => $version,
                'name' => 'Manômetro não acreditado', 'document_kind' => 'certificate', 'classification' => 'non_accredited',
                'renderer_key' => $renderer,
                'field_schema' => json_encode(['fields' => PressureGaugeTemplate::SCHEMA, 'standards' => PressureGaugeTemplate::STANDARD_FIELDS, 'rows' => PressureGaugeTemplate::RESULT_FIELDS], JSON_THROW_ON_ERROR),
                'renderer_checksum' => hash_file('sha256', resource_path('views/'.str_replace('.', '/', $renderer).'.blade.php')),
                'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('As versões documentais devem ser preservadas.');
    }
};
