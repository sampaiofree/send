<?php

namespace App\Actions\Executions;

use App\Models\ServiceExecutionItem;
use App\Services\Certificates\CertificateDraftEligibility;
use App\Services\Certificates\PressureGaugeTemplate;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

final class ExecutionDocument
{
    public function supports(ServiceExecutionItem $item): bool
    {
        return $item->requires_document && PressureGaugeTemplate::keyForClassification((string) $item->classification)
            && CertificateDraftEligibility::documentDefault($item)?->generation_mode === 'native';
    }

    public function measurements(ServiceExecutionItem $item, array $input): array
    {
        $data = Validator::make($input, ['technical' => 'nullable|array'])->validate();
        $technical = PressureGaugeTemplate::validate($data['technical'] ?? [], PressureGaugeTemplate::version($item->classification));

        return Arr::except($technical, ['procedure_description', 'environment_notes', 'standards_notes', 'results_notes', 'observations']);
    }

    public static function inherited(ServiceExecutionItem $item, bool $native): array
    {
        $source = $item->currentTechnicalRecord?->data ?? [];
        $fields = ['observations' => $source['notes'] ?? null];
        if ($native) {
            $fields += [
                'procedure_description' => $source['procedure'] ?? null,
                'environment_notes' => $source['conditions'] ?? null,
                'standards_notes' => $source['standards'] ?? null,
                'results_notes' => $source['results'] ?? null,
            ] + ($source['document']['technical'] ?? []);
        }

        return array_filter($fields, fn ($value) => filled($value));
    }
}
