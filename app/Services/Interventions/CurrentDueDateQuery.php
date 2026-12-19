<?php

namespace App\Services\Interventions;

use App\Enums\ExecutionItemStatus;
use App\Models\Asset;
use App\Models\ServiceExecutionItem;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final readonly class CurrentDueDateQuery
{
    public function __construct(private TenantContext $context) {}

    /** Predictions from execution records. Confirmation is reserved for the applicable technical/document workflow. */
    public function forAsset(User $actor, Asset $asset): Collection
    {
        Gate::forUser($actor)->authorize('view', $asset);

        return ServiceExecutionItem::query()->where('customer_id', $asset->customer_id)->where('asset_id', $asset->id)
            ->with(['currentTechnicalRecord', 'execution.workOrder', 'dueRecords.revision.certificate'])
            ->where(fn ($query) => $query->whereNotNull('performed_on')->orWhereNotNull('started_at'))
            ->get()->groupBy('service_id')
            ->map(fn (Collection $items) => $this->latest($items))->sortBy('service')->values();
    }

    private function latest(Collection $items): array
    {
        $timezone = $this->context->tenant()->timezone;
        $date = fn (ServiceExecutionItem $item) => $item->performed_on?->toDateString() ?? $item->started_at?->setTimezone($timezone)->toDateString();
        $latestDate = $items->map($date)->max();
        $candidates = $items->filter(fn (ServiceExecutionItem $item) => $date($item) === $latestDate);

        $time = function (ServiceExecutionItem $item) use ($timezone, $latestDate) {
            $instant = ($item->ended_at ?? $item->started_at)?->setTimezone($timezone);

            return $instant?->toDateString() === $latestDate ? $instant->format('H:i:s.u') : null;
        };
        $latest = $candidates->count() === 1 ? $candidates->first() : null;
        if ($candidates->count() > 1 && $candidates->every(fn ($item) => $time($item) !== null)) {
            $latestTime = $candidates->map($time)->max();
            $matches = $candidates->filter(fn ($item) => $time($item) === $latestTime);
            $latest = $matches->count() === 1 ? $matches->first() : null;
        }

        $performed = $latest?->status === ExecutionItemStatus::Performed;
        $confirmed = $performed ? $latest->confirmedDueRecord() : null;
        $ambiguous = $performed && ! $confirmed && $latest->dueRecords->isNotEmpty();
        $due = $confirmed ? $confirmed->definition() : ($performed && ! $ambiguous ? ($latest->currentTechnicalRecord?->data['next_intervention'] ?? []) : []);
        $nextDate = $due['next_due_date'] ?? null;

        return [
            'service_id' => ($latest ?? $candidates->first())->service_id,
            'service' => ($latest ?? $candidates->first())->service_snapshot['name'],
            'performed_on' => $latestDate,
            'item' => $latest,
            'definition' => $due,
            'date_state' => $performed && ! $ambiguous ? NextIntervention::dateState($nextDate) : 'unconfirmed',
            'confirmed' => $confirmed !== null,
            'status' => match (true) {
                $latest === null => 'Ocorrências com data ambígua',
                ! $performed => 'Ocorrência pendente ou não concluída',
                $ambiguous => 'Prazo sem confirmação vigente',
                $confirmed !== null => 'Confirmado pelo certificado publicado',
                $nextDate === null => 'Não definido',
                default => 'Previsão sem confirmação técnica',
            },
            'history' => $items->sortByDesc($date)->values(),
        ];
    }
}
