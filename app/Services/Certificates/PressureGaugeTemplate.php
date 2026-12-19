<?php

namespace App\Services\Certificates;

use App\Models\CertificateTemplateVersion;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class PressureGaugeTemplate
{
    public const KEY = 'pressure_gauge_non_accredited';

    public const RENDERER = 'pdf.pressure-gauge-non-accredited-v1';

    public const NUMBERED_RENDERER = 'pdf.pressure-gauge-non-accredited-v2';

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

    public static function available(): bool
    {
        return app()->runningUnitTests() || (app()->environment('local') && config('ui.preview_enabled')
            && str_starts_with(app(TenantContext::class)->tenant()->slug, 'ui-preview-'));
    }

    public static function version(): CertificateTemplateVersion
    {
        return CertificateTemplateVersion::query()->where('template_key', self::KEY)->where('version_no', 1)->where('active', true)->firstOrFail();
    }

    public static function numberedVersion(): CertificateTemplateVersion
    {
        return CertificateTemplateVersion::query()->where('template_key', self::KEY)->where('version_no', 2)->where('active', true)->firstOrFail();
    }

    public static function validate(mixed $input): array
    {
        $decimal = ['nullable', 'string', 'max:80', 'regex:/^[+-]?(?:\d+(?:[.,]\d+)?|[.,]\d+)(?:[eE][+-]?\d+)?$/D'];
        $rules = [
            'technical' => 'present|array:'.implode(',', [...array_keys(self::SCHEMA), 'standards', 'rows']),
            'technical.standards' => 'nullable|array|max:30',
            'technical.standards.*' => 'array:'.implode(',', array_keys(self::STANDARD_FIELDS)),
            'technical.rows' => 'nullable|array|max:100',
            'technical.rows.*' => 'array:'.implode(',', array_keys(self::RESULT_FIELDS)),
        ];
        foreach (self::SCHEMA as $key => $label) {
            $rules['technical.'.$key] = in_array($key, ['temperature', 'humidity'], true) ? $decimal
                : 'nullable|string|max:'.(in_array($key, ['procedure_code', 'test_fluid', 'indicated_unit', 'reference_unit'], true) ? 160 : 20000);
        }
        foreach (self::STANDARD_FIELDS as $key => $label) {
            $rules['technical.standards.*.'.$key] = match ($key) {
                'due_date' => 'nullable|date_format:Y-m-d',
                'uncertainty' => $decimal,
                default => 'nullable|string|max:255',
            };
        }
        foreach (self::RESULT_FIELDS as $key => $label) {
            $rules['technical.rows.*.'.$key] = $key === 'effective_dof' ? 'nullable|string|max:80' : $decimal;
        }
        $data = Validator::make(['technical' => $input], $rules)->validate()['technical'];
        foreach (['standards', 'rows'] as $key) {
            $data[$key] = array_values(array_filter(array_map(fn ($row) => array_filter($row, fn ($value) => filled($value)), $data[$key] ?? [])));
        }

        return array_filter($data, fn ($value) => filled($value));
    }

    public static function assertRenderer(CertificateTemplateVersion $version): void
    {
        $renderer = match ($version->version_no) {
            1 => self::RENDERER,
            2 => self::NUMBERED_RENDERER,
            default => null,
        };
        if ($version->template_key !== self::KEY || $renderer === null || $version->renderer_key !== $renderer
            || $version->field_schema != ['fields' => self::SCHEMA, 'standards' => self::STANDARD_FIELDS, 'rows' => self::RESULT_FIELDS]
            || ! hash_equals($version->renderer_checksum, hash_file('sha256', resource_path('views/'.str_replace('.', '/', $renderer).'.blade.php')))) {
            throw ValidationException::withMessages(['template' => 'A versão do modelo não está disponível para a prévia.']);
        }
    }
}
