<?php

namespace App\Services\ServiceCases;

use App\Enums\ExecutionItemStatus;
use App\Models\ServiceExecutionItem;
use App\Models\WorkOrder;
use App\Services\Certificates\CertificateWorkQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final readonly class CaseDocumentQueue
{
    public const LABELS = [
        'all' => 'Todos',
        'pending' => 'A elaborar',
        'draft' => 'Em elaboração',
        'returned' => 'Devolvidos',
        'to_check' => 'Para conferir',
        'to_approve' => 'Para aprovar',
        'approved' => 'Aprovados',
        'published' => 'Publicados',
        'cancelled' => 'Cancelados',
    ];

    public function __construct(private WorkOrder $order) {}

    public function items(): Builder
    {
        return ServiceExecutionItem::query()
            ->where('work_order_id', $this->order->id)
            ->where('customer_id', $this->order->customer_id)
            ->where('status', ExecutionItemStatus::Performed)
            ->where(fn (Builder $items) => $items->whereHas('certificates')
                ->orWhere(fn (Builder $pending) => $pending->where('requires_document', true)
                    ->whereDoesntHave('activeDocumentDispositions')));
    }

    public function filter(Builder $items, string $stage): Builder
    {
        return match ($stage) {
            'pending' => $items->whereDoesntHave('certificates'),
            'all' => $items,
            default => $items->whereHas('certificates', fn (Builder $documents) => CertificateWorkQueue::filterWorkflow($documents, $stage, auth()->user())),
        };
    }

    /** Count occurrences, including those with a replacement revision in progress, in one query. */
    public function counts(): array
    {
        $items = $this->items()->select('id')->withExists('certificates');
        $totals = ['COUNT(*) AS total', 'SUM(NOT certificates_exists) AS pending'];
        foreach (array_diff(array_keys(self::LABELS), ['all', 'pending']) as $stage) {
            $items->withExists(["certificates as has_{$stage}" => fn (Builder $documents) => CertificateWorkQueue::filterWorkflow($documents, $stage, auth()->user())]);
            $totals[] = "SUM(has_{$stage}) AS `{$stage}`";
        }
        $counts = (array) DB::query()->fromSub($items, 'items')->selectRaw(implode(', ', $totals))->first();

        return ['all' => (int) $counts['total']] + array_map('intval', $counts);
    }
}
