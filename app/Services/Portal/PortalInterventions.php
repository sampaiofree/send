<?php

namespace App\Services\Portal;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Interventions\NextIntervention;
use App\Services\Interventions\OccurrenceChronology;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class PortalInterventions
{
    public function __construct(private PortalAccess $access) {}

    /** Only equipment/service pairs with published documentary history are exposed. */
    public function forAssets(User $actor, Tenant $tenant, stdClass $selection, array $assetIds): Collection
    {
        $link = $this->access->revalidate($actor, $tenant, $selection);
        if ($assetIds === []) {
            return collect();
        }
        $records = DB::table('service_due_records as due')
            ->join('certificate_revisions as revision', fn (JoinClause $join) => $join->on('revision.tenant_id', '=', 'due.tenant_id')->on('revision.customer_id', '=', 'due.customer_id')->on('revision.id', '=', 'due.certificate_revision_id')->on('revision.execution_item_id', '=', 'due.execution_item_id'))
            ->join('certificates as certificate', fn (JoinClause $join) => $join->on('certificate.tenant_id', '=', 'revision.tenant_id')->on('certificate.customer_id', '=', 'revision.customer_id')->on('certificate.id', '=', 'revision.certificate_id'))
            ->where('due.tenant_id', $link->tenant_id)->where('due.customer_id', $link->customer_id)->whereIn('due.asset_id', $assetIds)
            ->whereIn('revision.status', ['published', 'superseded', 'cancelled'])
            ->select('due.asset_id', 'due.service_id', 'due.execution_item_id', 'due.next_due_date')
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(revision.service_snapshot, '$.name')) AS service_name")
            ->selectRaw("CASE WHEN revision.status='published' AND certificate.current_published_revision_id=revision.id THEN 1 ELSE 0 END AS current_document")
            ->orderByDesc('revision.issue_date')->orderByDesc('revision.id')->get();
        if ($records->isEmpty()) {
            return collect();
        }
        $occurrences = DB::table('service_execution_items')
            ->where('tenant_id', $link->tenant_id)->where('customer_id', $link->customer_id)
            ->whereIn('asset_id', $assetIds)->whereIn('service_id', $records->pluck('service_id')->unique())
            ->where(fn ($query) => $query->whereNotNull('performed_on')->orWhereNotNull('started_at'))
            ->select('id', 'asset_id', 'service_id', 'status', 'performed_on', 'started_at', 'ended_at')->get()
            ->groupBy(['asset_id', 'service_id']);

        return $records->groupBy(['asset_id', 'service_id'])->map(function (Collection $services, int $assetId) use ($occurrences, $tenant) {
            return $services->map(function (Collection $documents, int $serviceId) use ($occurrences, $assetId, $tenant) {
                $items = $occurrences->get($assetId, collect())->get($serviceId, collect());
                [, , $latest] = OccurrenceChronology::latest($items, $tenant->timezone);
                $current = $latest?->status === 'performed' ? $documents->where('execution_item_id', $latest->id)->where('current_document', 1) : collect();
                $confirmed = $current->count() === 1;
                $date = $confirmed ? $current->first()->next_due_date : null;

                return [
                    'service_id' => $serviceId, 'service' => $documents->first()->service_name, 'next_due_date' => $date,
                    'state' => $confirmed ? NextIntervention::dateState($date, $tenant->timezone) : 'unconfirmed',
                ];
            })->sortBy('service')->values();
        });
    }
}
