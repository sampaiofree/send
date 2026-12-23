<?php

namespace App\Http\Controllers;

use App\Actions\WorkOrders\GenerateOrderPdf;
use App\Enums\WorkOrderStatus;
use App\Filament\Support\CaseWorkOrderSheet;
use App\Models\ServiceCase;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class WorkOrderPrintController
{
    public function __invoke(string $tenant, int $case, int $revision): Response
    {
        $case = ServiceCase::findOrFail($case);
        Gate::authorize('view', $case);
        $order = $case->workOrder()->firstOrFail();
        Gate::authorize('view', $order);

        $current = $order->releasedRevision;
        if (! $current || $current->id !== $revision || $current->status !== 'released'
            || $order->operational_status === WorkOrderStatus::Cancelled || ! $current->snapshot) {
            return response('Esta revisão não está disponível para impressão. Volte ao atendimento e confira a OS vigente.', 409)
                ->header('Cache-Control', 'private, no-store');
        }

        $document = $current->document;
        if ($document && ! hash_equals($document->snapshot_hash, GenerateOrderPdf::digest($current))) {
            return response('Não foi possível confirmar a integridade da revisão. Solicite a conferência da OS.', 409)
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->view('filament.service-cases.work-order-print', [
            'sheet' => CaseWorkOrderSheet::data($case, $order, $current),
            'order' => $order, 'revision' => $current,
        ])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }
}
