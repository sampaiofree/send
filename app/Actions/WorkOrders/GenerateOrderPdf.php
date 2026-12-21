<?php

namespace App\Actions\WorkOrders;

use App\Models\ServiceCase;
use App\Models\User;
use App\Models\WorkOrderDocument;
use App\Models\WorkOrderRevision;
use App\Services\Documents\PdfRenderer;
use App\Services\Files\PrivateFiles;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Throwable;

final class GenerateOrderPdf
{
    private const TEMPLATE = 'pdf.work-order-v1';

    public function schedule(User $actor, WorkOrderRevision $revision): void
    {
        if (! ServiceCase::enabled()) {
            return;
        }
        $revision->refresh();
        $document = WorkOrderDocument::create([
            'work_order_revision_id' => $revision->id, 'customer_id' => $revision->customer_id,
            'snapshot_hash' => self::digest($revision), 'template' => self::TEMPLATE,
            'template_hash' => hash_file('sha256', view()->getFinder()->find(self::TEMPLATE)),
        ]);
        DB::afterCommit(function () use ($document, $actor) {
            try {
                if (app(TenantContext::class)->tenantId() === $document->tenant_id) {
                    $this->execute($actor, $document->id);
                }
            } catch (Throwable $failure) {
                report($failure);
            }
        });
    }

    private static function digest(WorkOrderRevision $revision): string
    {
        return hash('sha256', json_encode($revision->snapshot, JSON_THROW_ON_ERROR));
    }

    public static function check(User $actor, WorkOrderDocument $document): void
    {
        $revision = $document->revision;
        $gate = Gate::forUser($actor);
        $gate->authorize('view', $revision->workOrder);
        $gate->authorize('release', $revision->workOrder);
        throw_unless(in_array($revision->status, ['released', 'superseded'], true) && $document->template === self::TEMPLATE &&
            hash_equals($document->template_hash, hash_file('sha256', view()->getFinder()->find(self::TEMPLATE))) &&
            hash_equals($document->snapshot_hash, self::digest($revision)), RuntimeException::class, 'Confira a integridade da revisão e do modelo.');
    }

    public function execute(User $actor, int $id): void
    {
        $document = WorkOrderDocument::findOrFail($id);
        self::check($actor, $document);
        if ($document->stored_file_id) {
            return;
        }
        $bytes = app(PdfRenderer::class)->renderOrder($document->revision->snapshot);
        app(PrivateFiles::class)->storeOrderPdf($actor, $document, $bytes);
    }
}
