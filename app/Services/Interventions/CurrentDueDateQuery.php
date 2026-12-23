<?php

namespace App\Services\Interventions;

use App\Enums\ExecutionItemStatus;
use App\Models\Asset;
use App\Models\ServiceExecutionItem;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final readonly class CurrentDueDateQuery
{
    public function __construct(private TenantContext $context) {}

    /** A technical confirmation applies only to the current version of a document-free execution. */
    public function forAsset(User $actor, Asset $asset): Collection
    {
        Gate::forUser($actor)->authorize('view', $asset);

        return $this->summarize(ServiceExecutionItem::query()->where('customer_id', $asset->customer_id)->where('asset_id', $asset->id)
            ->with(['currentTechnicalRecord', 'execution.workOrder', 'dueRecords.revision.certificate'])
            ->where(fn ($query) => $query->whereNotNull('performed_on')->orWhereNotNull('started_at'))->get());
    }

    public function summarize(Collection $items): Collection
    {
        return $items->groupBy('service_id')->map(fn (Collection $occurrences) => $this->latest($occurrences))->sortBy('service')->values();
    }

    public function matchingAssets(User $actor, Builder $assets, array $filters): array
    {
        Gate::forUser($actor)->authorize('viewAny', Asset::class);
        $matches = [];
        $assets->select('assets.id')->reorder()->chunkById(150, function ($chunk) use ($filters, &$matches) {
            $items = ServiceExecutionItem::query()->whereIntegerInRaw('asset_id', $chunk->modelKeys())
                ->with(['currentTechnicalRecord', 'dueRecords.revision.certificate'])
                ->where(fn ($query) => $query->whereNotNull('performed_on')->orWhereNotNull('started_at'))->get()->groupBy('asset_id');
            foreach ($items as $assetId => $occurrences) {
                if ($this->summarize($occurrences)->contains(fn ($row) => DueDateFilter::matches($filters, $row['service'], $row['date_state'], $row['definition']['next_due_date'] ?? null))) {
                    $matches[] = $assetId;
                }
            }
        });

        return $matches;
    }

    private function latest(Collection $items): array
    {
        [$latestDate, $candidates, $latest] = OccurrenceChronology::latest($items, $this->context->tenant()->timezone);

        $performed = $latest?->status === ExecutionItemStatus::Performed;
        $confirmed = $performed ? $latest->confirmedDueRecord() : null;
        $ambiguous = $performed && ! $confirmed && $latest->requires_document && $latest->dueRecords->isNotEmpty();
        $due = $confirmed ? $confirmed->definition() : ($performed && ! $ambiguous ? ($latest->currentTechnicalRecord?->data['next_intervention'] ?? []) : []);
        $nextDate = $due['next_due_date'] ?? null;

        return [
            'service_id' => ($latest ?? $candidates->first())->service_id,
            'service' => ($latest ?? $candidates->first())->service_snapshot['name'],
            'performed_on' => $latestDate,
            'item' => $latest,
            'definition' => $due,
            'date_state' => $performed && ! $ambiguous ? NextIntervention::dateState($nextDate) : 'unconfirmed',
            'confirmed' => $confirmed !== null && $nextDate !== null,
            'status' => match (true) {
                $latest === null => 'Ocorrências com data ambígua',
                ! $performed => 'Ocorrência pendente ou não concluída',
                $ambiguous => 'Prazo sem confirmação vigente',
                $nextDate === null => 'Não definido',
                $confirmed !== null => $confirmed->confirmationLabel(),
                default => 'Previsão sem confirmação técnica',
            },
            'history' => $items->sortByDesc(fn ($item) => OccurrenceChronology::date($item, $this->context->tenant()->timezone))->values(),
        ];
    }
}
