<?php

namespace App\Services\Certificates;

use App\Enums\ExecutionItemStatus;
use App\Enums\FilePurpose;
use App\Models\AssetTypeVersion;
use App\Models\CertificateRevision;
use App\Services\AssetTypes\SpecificationValidator;
use App\Services\Interventions\NextIntervention;
use Illuminate\Validation\ValidationException;

final readonly class CertificateReviewReadiness
{
    public function __construct(private SpecificationValidator $specifications, private NextIntervention $nextIntervention) {}

    /** Provisional completeness criteria for the individual reference model (PV-03/PV-04). */
    public function issues(CertificateRevision $revision, bool $forIdentification = false): array
    {
        $issues = [];
        $item = $revision->certificate->item;
        if (! $item || $item->status !== ExecutionItemStatus::Performed || $item->classification !== $revision->classification
            || $item->customer_id !== $revision->customer_id || $item->asset_id !== ($revision->asset_snapshot['id'] ?? null)
            || $item->service_id !== ($revision->service_snapshot['id'] ?? null)
            || $item->performed_on?->toDateString() !== $revision->performed_on->toDateString()) {
            $issues[] = 'Confira a correspondência com a execução realizada, equipamento, cliente, serviço, classificação e data real.';
        }
        if ($revision->revision_no === 0 && $item && ($item->technicalCorrectionReason() || $item->current_technical_record_id !== $revision->technical_record_id)) {
            $issues[] = 'Aguarde a correção técnica da execução e confira o rascunho atualizado.';
        }
        $native = $revision->generation_mode === 'native';
        if ($native) {
            try {
                PressureGaugeTemplate::assertRenderer($revision->template);
            } catch (ValidationException) {
                $issues[] = 'O modelo versionado está indisponível.';
            }
        } elseif (! $forIdentification && ($issue = self::importIssue($revision))) {
            $issues[] = $issue;
        }
        if (! hash_equals($revision->content_hash, CertificateContent::hash($revision))) {
            $issues[] = 'A integridade do conteúdo salvo não foi confirmada.';
        }
        if (! $revision->issue_date) {
            $issues[] = 'Informe a data prevista de emissão.';
        }

        if ($native) {
            $tech = $revision->technical_snapshot;
            foreach (['procedure_description', 'temperature', 'humidity', 'indicated_unit', 'reference_unit'] as $field) {
                if (blank($tech[$field] ?? null)) {
                    $issues[] = 'Informe '.mb_strtolower(PressureGaugeTemplate::SCHEMA[$field]).'.';
                }
            }
            if (empty($tech['standards'])) {
                $issues[] = 'Informe ao menos um padrão de referência.';
            }
            foreach ($tech['standards'] ?? [] as $index => $standard) {
                foreach (['identifier', 'certificate_number', 'laboratory'] as $field) {
                    if (blank($standard[$field] ?? null)) {
                        $issues[] = 'Padrão '.($index + 1).': informe '.mb_strtolower(PressureGaugeTemplate::STANDARD_FIELDS[$field]).'.';
                    }
                }
            }
            if (empty($tech['rows'])) {
                $issues[] = 'Informe ao menos um ponto de medição.';
            }
            foreach ($tech['rows'] ?? [] as $index => $row) {
                if (blank($row['indicated'] ?? null) || collect(['cycle_1_up', 'cycle_1_down', 'cycle_2_up', 'cycle_2_down'])->every(fn ($field) => blank($row[$field] ?? null))) {
                    $issues[] = 'Ponto '.($index + 1).': informe a indicação e uma leitura de referência.';
                }
            }
            try {
                PressureGaugeTemplate::validate($tech, $revision->template);
            } catch (ValidationException $failure) {
                $issues = [...$issues, ...collect($failure->errors())->flatten()->all()];
            }
        }
        try {
            $this->nextIntervention->validateForDate($revision->performed_on, [
                'next_due_date' => $revision->next_due_date?->toDateString(), 'source' => $revision->due_date_source,
                'recurrence_value' => $revision->recurrence_value, 'recurrence_unit' => $revision->recurrence_unit, 'notes' => $revision->due_date_notes,
            ]);
        } catch (ValidationException $failure) {
            $issues = [...$issues, ...collect($failure->errors())->flatten()->all()];
        }

        $asset = $revision->asset_snapshot;
        if (empty($asset['id'])) {
            return array_values(array_unique($issues));
        }
        $version = AssetTypeVersion::query()->find($asset['asset_type_version_id'] ?? null);
        if (! $version || $version->asset_type_id !== ($asset['asset_type_id'] ?? null) || $version->schema['fields'] != ($asset['specification_fields'] ?? [])) {
            $issues[] = 'Confira a versão das especificações técnicas do equipamento.';
        } else {
            foreach ($version->schema['fields'] as $field) {
                if ($field['required'] && blank($asset['specifications'][$field['key']] ?? null)) {
                    $issues[] = 'Especificação obrigatória: '.$field['label'].'. Complemente o equipamento e atualize o rascunho.';
                }
            }
            try {
                $this->specifications->values($version->schema, $asset['specifications'] ?? [], requireComplete: false);
            } catch (ValidationException) {
                $issues[] = 'Confira os valores das especificações técnicas vinculadas.';
            }
        }

        return array_values(array_unique($issues));
    }

    public static function importIssue(CertificateRevision $revision): ?string
    {
        $source = $revision->sourcePdf;
        if (! $source || $source->purpose !== FilePurpose::CertificateSource || $source->status !== 'ready' || $source->customer_id !== $revision->customer_id || ! hash_equals($source->sha256, $revision->source_pdf_sha256 ?? '')) {
            return 'Importe o PDF da revisão com a identidade e o QR correspondentes.';
        }
        if ($revision->import_status !== 'ready') {
            return 'O arquivo original preservado aguarda tratamento ou conferência de identidade e QR.';
        }

        return hash_equals($revision->source_identity_hash ?? '', CertificateContent::importIdentityHash($revision))
            ? null : 'Os dados do documento mudaram. Importe e confirme novamente o PDF correspondente.';
    }

    public function assertReady(CertificateRevision $revision, bool $forIdentification = false): void
    {
        if ($issues = $this->issues($revision, $forIdentification)) {
            throw ValidationException::withMessages(['review' => $issues]);
        }
    }
}
