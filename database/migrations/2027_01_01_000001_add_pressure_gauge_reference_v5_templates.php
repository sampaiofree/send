<?php

use App\Services\Certificates\PressureGaugeTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $checksum = PressureGaugeTemplate::referenceV5Checksum();
        $schema = json_encode(PressureGaugeTemplate::schema(true), JSON_THROW_ON_ERROR);
        $now = now();
        $rows = [];

        foreach (['non_accredited' => [13, 14], 'accredited' => [9, 10]] as $classification => $versions) {
            foreach ($versions as $version) {
                $rows[] = [
                    'template_key' => PressureGaugeTemplate::keyForClassification($classification),
                    'version_no' => $version,
                    'name' => $classification === 'accredited' ? 'Manômetro acreditado' : PressureGaugeTemplate::NAME,
                    'document_kind' => 'certificate',
                    'classification' => $classification,
                    'renderer_key' => PressureGaugeTemplate::REFERENCE_RENDERER_V5,
                    'field_schema' => $schema,
                    'renderer_checksum' => $checksum,
                    'active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::table('certificate_template_versions')->insert($rows);
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve as versões dos modelos e o histórico documental.');
    }
};
