<?php

namespace App\Services\Certificates;

use App\Models\CertificateTemplateVersion;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class PressureGaugeTemplate
{
    public const KEY = 'pressure_gauge_non_accredited';

    public const ACCREDITED_KEY = 'pressure_gauge_accredited';

    public const REFERENCE_RENDERER = 'pdf.pressure-gauge-reference-v1';

    public const REFERENCE_RENDERER_V2 = 'pdf.pressure-gauge-reference-v2';

    public const REFERENCE_RENDERER_V3 = 'pdf.pressure-gauge-reference-v3';

    public const REFERENCE_RENDERER_V4 = 'pdf.pressure-gauge-reference-v4';

    public const REFERENCE_RENDERER_V5 = 'pdf.pressure-gauge-reference-v5';

    public const RENDERER = 'pdf.pressure-gauge-non-accredited-v1';

    public const NUMBERED_RENDERER = 'pdf.pressure-gauge-non-accredited-v2';

    public const LOCATION_RENDERER = 'pdf.pressure-gauge-non-accredited-v3';

    public const LOCATION_NUMBERED_RENDERER = 'pdf.pressure-gauge-non-accredited-v4';

    public static function isNumbered(CertificateTemplateVersion $version): bool
    {
        return in_array($version->renderer_key, [self::NUMBERED_RENDERER, self::LOCATION_NUMBERED_RENDERER], true)
            || (self::isReference($version) && $version->version_no % 2 === 0);
    }

    public const NAME = 'Manômetro não acreditado';

    public const SCHEMA = [
        'procedure_code' => 'Código do procedimento',
        'procedure_description' => 'Procedimento utilizado',
        'temperature' => 'Temperatura (°C)',
        'humidity' => 'Umidade relativa (%)',
        'test_fluid' => 'Fluido de ensaio',
        'environment_notes' => 'Condições ambientais',
        'standards_notes' => 'Padrões registrados na execução',
        'results_notes' => 'Resultados registrados na execução',
        'indicated_unit' => 'Unidade indicada',
        'reference_unit' => 'Unidade de referência',
        'observations' => 'Observações',
    ];

    public const STANDARD_FIELDS = [
        'identifier' => 'Identificação',
        'serial_number' => 'Número de série',
        'certificate_number' => 'Certificado de referência',
        'laboratory' => 'Laboratório emissor',
        'due_date' => 'Próxima intervenção do padrão',
        'uncertainty' => 'Incerteza',
        'uncertainty_unit' => 'Unidade da incerteza',
        'traceability' => 'Rastreabilidade',
    ];

    public const RESULT_FIELDS = [
        'indicated' => 'Indicação',
        'cycle_1_up' => 'Ciclo 1 crescente',
        'cycle_1_down' => 'Ciclo 1 decrescente',
        'cycle_2_up' => 'Ciclo 2 crescente',
        'cycle_2_down' => 'Ciclo 2 decrescente',
        'expanded_uncertainty' => 'Incerteza expandida',
        'coverage_factor' => 'Fator de abrangência',
        'effective_dof' => 'Graus de liberdade efetivos',
    ];

    public const REFERENCE_FIELDS = [
        'calibrated_range' => 'Faixa calibrada',
        'temperature_variation' => 'Variação de temperatura (°C)',
        'humidity_variation' => 'Variação de umidade (%)',
        'si_unit' => 'Unidade SI',
        'uncertainty_unit' => 'Unidade da incerteza expandida',
        'hysteresis' => 'Histerese (%)',
        'repeatability' => 'Repetibilidade (%)',
        'fiducial_error' => 'Erro fiducial (%)',
        'fiducial_error_point' => 'Ponto do erro fiducial',
        'curve_intercept' => 'Coeficiente a da curva',
        'curve_slope' => 'Coeficiente b da curva',
        'curve_uncertainty' => 'Incerteza da curva',
        'correlation_coefficient' => 'Coeficiente de correlação',
    ];

    public const REFERENCE_STANDARD_FIELDS = ['instrument' => 'Instrumento padrão'] + self::STANDARD_FIELDS;

    public const REFERENCE_RESULT_FIELDS = ['indicated_si' => 'Indicação em SI'] + self::RESULT_FIELDS;

    public static function keyForClassification(string $classification): ?string
    {
        return match ($classification) {
            'non_accredited' => self::KEY,
            'accredited' => self::ACCREDITED_KEY,
            default => null,
        };
    }

    public static function isReference(CertificateTemplateVersion $version): bool
    {
        return in_array($version->renderer_key, [self::REFERENCE_RENDERER, self::REFERENCE_RENDERER_V2, self::REFERENCE_RENDERER_V3, self::REFERENCE_RENDERER_V4, self::REFERENCE_RENDERER_V5], true);
    }

    public static function supportsLocation(?CertificateTemplateVersion $version): bool
    {
        return $version && (self::isReference($version) || in_array($version->renderer_key, [self::LOCATION_RENDERER, self::LOCATION_NUMBERED_RENDERER], true));
    }

    public static function schema(bool $reference): array
    {
        return $reference
            ? ['fields' => self::SCHEMA + self::REFERENCE_FIELDS, 'standards' => self::REFERENCE_STANDARD_FIELDS, 'rows' => self::REFERENCE_RESULT_FIELDS]
            : ['fields' => self::SCHEMA, 'standards' => self::STANDARD_FIELDS, 'rows' => self::RESULT_FIELDS];
    }

    public static function version(string $classification = 'non_accredited'): CertificateTemplateVersion
    {
        return CertificateTemplateVersion::query()->where('template_key', self::keyForClassification($classification))->where('version_no', $classification === 'accredited' ? 9 : 13)->where('active', true)->firstOrFail();
    }

    // Before number allocation, compatible drafts preview the same layout that will be frozen at submission.
    public static function forRendering(CertificateTemplateVersion $version): CertificateTemplateVersion
    {
        self::assertRenderer($version);
        if (self::isReference($version) && ! self::isNumbered($version) && $version->renderer_key !== self::REFERENCE_RENDERER_V5) {
            $version = self::version($version->classification);
            self::assertRenderer($version);
        }

        return $version;
    }

    public static function draftVersion(CertificateTemplateVersion $published): CertificateTemplateVersion
    {
        self::assertRenderer($published);
        throw_unless(self::isNumbered($published), ValidationException::withMessages(['template' => 'O modelo publicado não possui a identificação esperada.']));

        return CertificateTemplateVersion::query()->where('template_key', $published->template_key)->where('version_no', $published->version_no - 1)->where('active', true)->firstOrFail();
    }

    public static function numberedVersion(CertificateTemplateVersion $draft): CertificateTemplateVersion
    {
        return CertificateTemplateVersion::query()->where('template_key', $draft->template_key)->where('version_no', $draft->version_no + 1)->where('active', true)->firstOrFail();
    }

    public static function validate(mixed $input, CertificateTemplateVersion $version): array
    {
        $schema = self::schema(self::isReference($version));
        $decimal = ['nullable', 'string', 'max:80', 'regex:/^[+-]?(?:\d+(?:[.,]\d+)?|[.,]\d+)(?:[eE][+-]?\d+)?$/D'];
        $rules = [
            'technical' => 'present|array:'.implode(',', [...array_keys($schema['fields']), 'standards', 'rows']),
            'technical.standards' => 'nullable|array|max:30',
            'technical.standards.*' => 'array:'.implode(',', array_keys($schema['standards'])),
            'technical.rows' => 'nullable|array|max:100',
            'technical.rows.*' => 'array:'.implode(',', array_keys($schema['rows'])),
        ];
        foreach ($schema['fields'] as $key => $label) {
            $rules['technical.'.$key] = in_array($key, ['temperature', 'humidity', 'temperature_variation', 'humidity_variation', 'hysteresis', 'repeatability', 'fiducial_error', 'curve_intercept', 'curve_slope', 'curve_uncertainty', 'correlation_coefficient'], true) ? $decimal
                : 'nullable|string|max:'.(in_array($key, ['procedure_code', 'test_fluid', 'indicated_unit', 'reference_unit', 'si_unit', 'uncertainty_unit', 'calibrated_range', 'fiducial_error_point'], true) ? 160 : 20000);
        }
        foreach ($schema['standards'] as $key => $label) {
            $rules['technical.standards.*.'.$key] = match ($key) {
                'due_date' => 'nullable|date_format:Y-m-d',
                'uncertainty' => $decimal,
                default => 'nullable|string|max:255',
            };
        }
        foreach ($schema['rows'] as $key => $label) {
            $rules['technical.rows.*.'.$key] = $key === 'effective_dof' ? 'nullable|string|max:80' : $decimal;
        }
        $data = Validator::make(['technical' => $input], $rules)->validate()['technical'];
        foreach (['standards', 'rows'] as $key) {
            $data[$key] = array_values(array_filter(array_map(fn ($row) => array_filter($row, fn ($value) => filled($value)), $data[$key] ?? [])));
        }

        return array_filter($data, fn ($value) => filled($value));
    }

    public static function referenceV4Checksum(): string
    {
        return self::referenceChecksum(self::REFERENCE_RENDERER_V4);
    }

    public static function referenceV5Checksum(): string
    {
        return self::referenceChecksum(self::REFERENCE_RENDERER_V5);
    }

    private static function referenceChecksum(string $renderer): string
    {
        $files = [
            'views/'.str_replace('.', '/', $renderer).'.blade.php',
            'pdf/gauge-v4/cambria-regular-subset.ttf',
            'pdf/gauge-v4/cambria-bold-subset.ttf',
            'pdf/gauge-v4/send.png',
        ];

        return hash('sha256', implode('', array_map(fn ($file) => hash_file('sha256', resource_path($file)), $files)));
    }

    public static function assertRenderer(CertificateTemplateVersion $version): void
    {
        $renderer = match ([$version->template_key, $version->version_no]) {
            [self::KEY, 1] => self::RENDERER,
            [self::KEY, 2] => self::NUMBERED_RENDERER,
            [self::KEY, 3] => self::LOCATION_RENDERER,
            [self::KEY, 4] => self::LOCATION_NUMBERED_RENDERER,
            [self::KEY, 5], [self::KEY, 6], [self::ACCREDITED_KEY, 1], [self::ACCREDITED_KEY, 2] => self::REFERENCE_RENDERER,
            [self::KEY, 7], [self::KEY, 8], [self::ACCREDITED_KEY, 3], [self::ACCREDITED_KEY, 4] => self::REFERENCE_RENDERER_V2,
            [self::KEY, 9], [self::KEY, 10], [self::ACCREDITED_KEY, 5], [self::ACCREDITED_KEY, 6] => self::REFERENCE_RENDERER_V3,
            [self::KEY, 11], [self::KEY, 12], [self::ACCREDITED_KEY, 7], [self::ACCREDITED_KEY, 8] => self::REFERENCE_RENDERER_V4,
            [self::KEY, 13], [self::KEY, 14], [self::ACCREDITED_KEY, 9], [self::ACCREDITED_KEY, 10] => self::REFERENCE_RENDERER_V5,
            default => null,
        };
        if ($version->template_key !== self::keyForClassification($version->classification) || $renderer === null || $version->renderer_key !== $renderer
            || $version->field_schema != self::schema(self::isReference($version))
            || ! hash_equals($version->renderer_checksum, in_array($renderer, [self::REFERENCE_RENDERER_V4, self::REFERENCE_RENDERER_V5], true) ? self::referenceChecksum($renderer) : hash_file('sha256', resource_path('views/'.str_replace('.', '/', $renderer).'.blade.php')))) {
            throw ValidationException::withMessages(['template' => 'A versão do modelo não está disponível para a prévia.']);
        }
    }
}
