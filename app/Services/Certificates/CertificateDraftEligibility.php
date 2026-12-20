<?php

namespace App\Services\Certificates;

use App\Enums\ExecutionItemStatus;
use App\Models\ServiceDocumentDefault;
use App\Models\ServiceExecutionItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

final class CertificateDraftEligibility
{
    private array $availableTemplates = [];

    public static function documentDefault(ServiceExecutionItem $item): ?ServiceDocumentDefault
    {
        return $item->service?->documentDefaults->first(fn ($default) => $default->classification->value === $item->classification);
    }

    public static function eligible(ServiceExecutionItem $item): bool
    {
        return (new self)->blockingReason($item) === null;
    }

    public function blockingReason(ServiceExecutionItem $item): ?string
    {
        if ($item->status !== ExecutionItemStatus::Performed || ! $item->requires_document) {
            return 'O serviço não foi executado ou dispensa documento.';
        }
        if ($item->relationLoaded('activeDocumentDispositions')
            ? $item->activeDocumentDispositions->isNotEmpty()
            : $item->activeDocumentDispositions()->exists()) {
            return 'A execução já tem destinação documental final.';
        }
        $key = PressureGaugeTemplate::keyForClassification((string) $item->classification);
        if (! $key) {
            return 'Confirme a classificação da execução.';
        }
        if (! $item->performed_on) {
            return 'Informe a data de execução.';
        }
        $service = $item->service;
        $default = self::documentDefault($item);
        if (! $service || ! $default) {
            return 'Configure o documento esperado para esta classificação no serviço.';
        }
        if (($service->requires_asset || $default->generation_mode === 'native') && ! $item->asset_id) {
            return 'Vincule o equipamento à execução.';
        }
        if ($item->asset_id && empty($item->asset_snapshot['asset_type_version_id'])) {
            return 'Confira a versão do tipo de equipamento na execução.';
        }
        if ($default->generation_mode === 'imported') {
            return in_array($default->document_kind, ['certificate', 'report'], true) ? null : 'Confira o tipo de documento para importação.';
        }
        if (! $service->acceptsAssetType((int) ($item->asset_snapshot['asset_type_id'] ?? 0)) || $service->assetTypeLinks->count() !== 1) {
            return 'Confira a compatibilidade do equipamento com o serviço.';
        }
        if ($default->document_kind !== 'certificate' || $default->generation_mode !== 'native' || $default->template_key !== $key) {
            return 'Configure o modelo de certificado para esta classificação.';
        }

        $available = $this->availableTemplates[$key] ??= $this->templateAvailable($item->classification);

        return $available ? null : 'O modelo de certificado está indisponível. Confira a versão configurada.';
    }

    private function templateAvailable(string $classification): bool
    {
        try {
            PressureGaugeTemplate::assertRenderer(PressureGaugeTemplate::version($classification));

            return true;
        } catch (ModelNotFoundException|ValidationException) {
            return false;
        }
    }

    public static function query(): Builder
    {
        return CertificateWorkQueue::obligations()->whereDoesntHave('certificates')
            ->whereIn('classification', ['non_accredited', 'accredited'])->whereNotNull('performed_on')
            ->whereHas('service.documentDefaults', fn ($query) => $query->whereColumn('classification', 'service_execution_items.classification')->whereIn('document_kind', ['certificate', 'report'])
                ->where(fn ($mode) => $mode->where('generation_mode', 'imported')->orWhere(fn ($native) => $native->where('generation_mode', 'native')->whereIn('template_key', [PressureGaugeTemplate::KEY, PressureGaugeTemplate::ACCREDITED_KEY]))))
            ->with(['activeDocumentDispositions', 'service.assetTypeLinks', 'service.documentDefaults', 'execution.workOrder.number']);
    }
}
