<?php

namespace App\Filament\Support;

use App\Enums\WorkOrderStatus;
use App\Filament\Resources\CustomerRequestResource;
use App\Filament\Resources\ProposalResource;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\WorkOrderResource;
use App\Models\ActivityLog;
use App\Models\ServiceCase;
use App\Services\Proposals\ProposalStageDurations;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final readonly class OperationMetrics
{
    public function __construct(private ProposalStageDurations $proposals, private TenantContext $context) {}

    /** Only the overview's server-authorized cards participate. */
    public function annotate(array $cards): array
    {
        $now = CarbonImmutable::now('UTC');
        $stages = array_column($cards, 'stage');
        $stats = [];
        if (in_array('requests', $stages, true)) {
            $stats['requests'] = $this->requests($now);
        }
        if (array_intersect($stages, ['action_required', 'awaiting_approval'])) {
            $stats += $this->commercial($now, $stages);
        }
        if (in_array('awaiting_execution', $stages, true)) {
            $stats += $this->orders($now);
        }

        foreach ($cards as $key => $card) {
            if (! isset($card['stage'])) {
                continue;
            }
            $stage = $card['stage'];
            $average = $stats[$stage]['average'] ?? null;
            $wait = $stats[$stage]['wait'] ?? null;
            $cards[$key]['metrics'] = [
                'average' => $average === null ? null : self::duration((int) round($average)),
                'longest' => $card['count'] && $wait !== null ? self::duration((int) $wait) : null,
            ];
        }

        return $cards;
    }

    private function source(Builder $query, string $foreignKey): Builder
    {
        if (! ServiceCase::navigation()) {
            return $query;
        }

        $table = $query->getModel()->getTable();
        $cases = ServiceCaseResource::getEloquentQuery()->select('tenant_id', 'customer_id', $foreignKey);

        return $query->joinSub($cases, 'service_cases', fn (JoinClause $join) => $join
            ->on("service_cases.$foreignKey", "$table.id")
            ->on('service_cases.tenant_id', "$table.tenant_id")
            ->on('service_cases.customer_id', "$table.customer_id"));
    }

    private function events(string $subject, string ...$actions): Builder
    {
        return ActivityLog::query()->where('tenant_id', $this->context->tenantId())
            ->where('subject_type', $subject)->whereIn('action', $actions)
            ->select('tenant_id', 'customer_id', 'subject_id')->selectRaw('MIN(occurred_at) AS event_at')
            ->groupBy('tenant_id', 'customer_id', 'subject_id');
    }

    private function requests(CarbonImmutable $now): array
    {
        $commercial = ! ServiceCase::navigation() || ProposalResource::canViewAny();
        $exit = $commercial ? 'customer_request.converted' : 'customer_request.submitted';
        $query = $this->source(CustomerRequestResource::getEloquentQuery(), 'customer_request_id')
            ->leftJoinSub($this->events('customer_request', $exit, 'customer_request.cancelled'), 'exits', fn (JoinClause $join) => $join
                ->on('exits.subject_id', 'customer_requests.id')->on('exits.tenant_id', 'customer_requests.tenant_id')
                ->on('exits.customer_id', 'customer_requests.customer_id'))
            ->leftJoin('customer_request_conversions as links', fn (JoinClause $join) => $join
                ->on('links.customer_request_id', 'customer_requests.id')->on('links.tenant_id', 'customer_requests.tenant_id')
                ->on('links.customer_id', 'customer_requests.customer_id'))
            ->where(fn ($q) => $q->whereNull('links.id')->orWhere('links.link_type', 'conversion'))
            ->select('customer_requests.created_at as entered', 'exits.event_at as exited')
            ->selectRaw($commercial
                ? "customer_requests.status IN ('draft','completed','awaiting_proposal') AND links.id IS NULL AS active"
                : "customer_requests.status = 'draft' AS active");

        return $this->summary($query, $now);
    }

    private function orders(CarbonImmutable $now): array
    {
        $orders = $this->source(WorkOrderResource::getEloquentQuery(), 'work_order_id');
        $joinEvent = fn (JoinClause $join) => $join
            ->on('events.subject_id', 'work_orders.id')->on('events.tenant_id', 'work_orders.tenant_id')
            ->on('events.customer_id', 'work_orders.customer_id');
        $statuses = array_column(WorkOrderResource::AWAITING_EXECUTION, 'value');
        // A direct closure ends the wait only if the previous status confirms it.
        $exits = $this->events('work_order', 'work_order.execution_started', 'work_order.completed', 'work_order.cancelled')
            ->where(fn ($q) => $q->where('action', 'work_order.execution_started')->orWhereIn('before_data->operational_status', $statuses));
        // ActivityRecorder stores whole seconds. Match that precision for closed intervals.
        $waiting = (clone $orders)->leftJoinSub($exits, 'events', $joinEvent)
            ->select('events.event_at as exited')
            ->selectRaw('IF(events.event_at IS NULL, work_orders.created_at, TIMESTAMPADD(MICROSECOND, -MICROSECOND(work_orders.created_at), work_orders.created_at)) AS entered')
            ->selectRaw('operational_status IN ('.implode(',', array_fill(0, count($statuses), '?')).') AS active', $statuses);
        $running = $orders->joinSub($this->events('work_order', 'work_order.execution_started'), 'events', $joinEvent)
            ->select('events.event_at as entered')
            ->selectRaw('COALESCE(work_orders.completed_at, work_orders.cancelled_at) AS exited')
            ->selectRaw('operational_status = ? AS active', [WorkOrderStatus::InProgress->value]);

        return [
            'awaiting_execution' => $this->summary($waiting, $now),
            'in_progress' => $this->summary($running, $now),
        ];
    }

    /** Closed intervals contribute to the mean, open ones to the longest wait. */
    private function summary(Builder $intervals, CarbonImmutable $now): array
    {
        $at = $now->format('Y-m-d H:i:s.u');
        $row = DB::query()->fromSub($intervals, 'intervals')
            ->where('entered', '<=', $at)
            ->where(fn ($q) => $q->where('active', true)->orWhere(fn ($q) => $q
                ->whereColumn('exited', '>=', 'entered')->where('exited', '<=', $at)))
            ->selectRaw('AVG(IF(active, NULL, TIMESTAMPDIFF(SECOND, entered, exited))) AS average')
            ->selectRaw('TIMESTAMPDIFF(SECOND, MIN(IF(active, entered, NULL)), ?) AS wait_seconds', [$at])
            ->first();

        return ['wait' => $row->wait_seconds, 'average' => $row->average];
    }

    private function commercial(CarbonImmutable $now, array $stages): array
    {
        $stats = $totals = $samples = [];
        $source = $this->source(ProposalResource::getEloquentQuery(), 'proposal_id');
        $this->proposals->collect($source, $now, $this->context->tenant()->timezone,
            function (string $stage, CarbonImmutable $start, ?CarbonImmutable $end) use ($now, $stages, &$stats, &$totals, &$samples) {
                if (! in_array($stage, $stages, true)) {
                    return;
                }
                if ($end) {
                    $totals[$stage] = ($totals[$stage] ?? 0) + (int) $start->diffInSeconds($end);
                    $samples[$stage] = ($samples[$stage] ?? 0) + 1;

                    return;
                }
                $stats[$stage]['wait'] = max($stats[$stage]['wait'] ?? 0, (int) $start->diffInSeconds($now));
            });
        foreach ($totals as $stage => $total) {
            $stats[$stage]['average'] = $total / $samples[$stage];
        }

        return $stats;
    }

    private static function duration(int $seconds): string
    {
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $parts = array_filter([
            $days ? $days.($days === 1 ? ' dia' : ' dias') : null,
            $hours ? $hours.'h' : null,
            $minutes ? $minutes.'min' : null,
        ]);

        return $parts ? implode(' e ', array_slice($parts, 0, 2)) : 'Menos de 1 min';
    }
}
