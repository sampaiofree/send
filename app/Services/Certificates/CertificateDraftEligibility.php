<?php

namespace App\Services\Certificates;

use App\Enums\ExecutionItemStatus;
use App\Models\ServiceExecutionItem;
use Illuminate\Database\Eloquent\Builder;

final class CertificateDraftEligibility
{
    public static function eligible(ServiceExecutionItem $item): bool
    {
        if ($item->status !== ExecutionItemStatus::Performed || $item->classification !== 'non_accredited'
            || ! $item->requires_document || ! $item->asset_id || ! $item->performed_on) {
            return false;
        }

        $service = $item->service;

        return $service && $service->acceptsAssetType((int) $item->asset_snapshot['asset_type_id'])
            && $service->assetTypeLinks->count() === 1
            && $service->documentDefaults->contains(fn ($default) => $default->classification->value === 'non_accredited'
                && $default->document_kind === 'certificate' && $default->generation_mode === 'native' && $default->template_key === PressureGaugeTemplate::KEY);
    }

    public static function query(): Builder
    {
        return ServiceExecutionItem::query()->where('status', 'performed')->where('classification', 'non_accredited')
            ->where('requires_document', true)->whereNotNull('asset_id')->whereDoesntHave('certificates')
            ->whereHas('service.documentDefaults', fn ($query) => $query->where('classification', 'non_accredited')->where('document_kind', 'certificate')
                ->where('generation_mode', 'native')->where('template_key', PressureGaugeTemplate::KEY))
            ->with(['service.assetTypeLinks', 'service.documentDefaults', 'execution.workOrder.number']);
    }
}
