<?php

namespace App\Services\Certificates;

use App\Enums\ExecutionItemStatus;
use App\Models\ServiceDocumentDefault;
use App\Models\ServiceExecutionItem;
use Illuminate\Database\Eloquent\Builder;

final class CertificateDraftEligibility
{
    public static function documentDefault(ServiceExecutionItem $item): ?ServiceDocumentDefault
    {
        return $item->service?->documentDefaults->first(fn ($default) => $default->classification->value === $item->classification);
    }

    public static function eligible(ServiceExecutionItem $item): bool
    {
        if ($item->status !== ExecutionItemStatus::Performed || ! PressureGaugeTemplate::keyForClassification((string) $item->classification)
            || ! $item->requires_document || ! $item->performed_on || $item->documentDispositions()->active()->exists()) {
            return false;
        }
        $service = $item->service;
        $default = self::documentDefault($item);
        if (! $service || ! $default || ($service->requires_asset && ! $item->asset_id)) {
            return false;
        }
        if ($default->generation_mode === 'imported') {
            return in_array($default->document_kind, ['certificate', 'report'], true);
        }

        return $item->asset_id && $service->acceptsAssetType((int) $item->asset_snapshot['asset_type_id'])
            && $service->assetTypeLinks->count() === 1 && $default->document_kind === 'certificate'
            && $default->generation_mode === 'native' && $default->template_key === PressureGaugeTemplate::keyForClassification($item->classification);
    }

    public static function query(): Builder
    {
        return ServiceExecutionItem::query()->where('status', 'performed')->whereIn('classification', ['non_accredited', 'accredited'])
            ->where('requires_document', true)->whereDoesntHave('certificates')->whereDoesntHave('documentDispositions', fn ($query) => $query->active())
            ->whereHas('service.documentDefaults', fn ($query) => $query->whereColumn('classification', 'service_execution_items.classification')->whereIn('document_kind', ['certificate', 'report'])
                ->where(fn ($mode) => $mode->where('generation_mode', 'imported')->orWhere(fn ($native) => $native->where('generation_mode', 'native')->whereIn('template_key', [PressureGaugeTemplate::KEY, PressureGaugeTemplate::ACCREDITED_KEY]))))
            ->with(['service.assetTypeLinks', 'service.documentDefaults', 'execution.workOrder.number']);
    }
}
