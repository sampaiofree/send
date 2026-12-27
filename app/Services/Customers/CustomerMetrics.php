<?php

namespace App\Services\Customers;

use App\Enums\ExecutionItemStatus;
use App\Enums\WorkOrderStatus;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\ServiceExecutionItem;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Gate;

final readonly class CustomerMetrics
{
    public function __construct(private TenantContext $context) {}

    /** @return array<string, int> */
    public function counts(User $actor): array
    {
        Gate::forUser($actor)->authorize('viewMetrics', Customer::class);

        // Each source contributes at most one row per customer, including repeat orders and visits.
        $query = Customer::query()
            ->leftJoinSub($this->waiting(), 'waiting', $this->forCustomer('waiting'))
            ->leftJoinSub($this->contracts(), 'contracts', $this->forCustomer('contracts'))
            ->leftJoinSub($this->services(), 'services', $this->forCustomer('services'))
            ->selectRaw('COUNT(*) AS total');

        foreach ($this->conditions() as $key => [$condition, $bindings]) {
            $query->selectRaw("COUNT(CASE WHEN $condition THEN 1 END) AS $key", $bindings);
        }

        return array_map('intval', (array) $query->toBase()->first());
    }

    /** @param Builder<Customer> $query */
    public function filter(User $actor, Builder $query, string $metric): Builder
    {
        Gate::forUser($actor)->authorize('viewMetrics', Customer::class);

        if ($metric === 'total') {
            return $query;
        }
        $conditions = $this->conditions();
        if (! isset($conditions[$metric])) {
            return $query->whereRaw('1 = 0');
        }

        if ($query->getQuery()->columns === null) {
            $query->select('customers.*');
        }
        match ($metric) {
            'awaiting_proposal' => $query->joinSub($this->waiting(), 'waiting', $this->forCustomer('waiting')),
            'in_service', 'never_hired' => $query->leftJoinSub($this->contracts(), 'contracts', $this->forCustomer('contracts')),
            default => $query->joinSub($this->services(), 'services', $this->forCustomer('services'))
                ->addSelect('services.last_service_date'),
        };

        return $query->whereRaw(...$conditions[$metric]);
    }

    private function forCustomer(string $source): Closure
    {
        return fn (JoinClause $join) => $join->on("$source.tenant_id", '=', 'customers.tenant_id')
            ->on("$source.customer_id", '=', 'customers.id');
    }

    private function waiting(): Builder
    {
        return CustomerRequest::query()->waitingForProposal()->select('tenant_id', 'customer_id')->distinct();
    }

    private function contracts(): Builder
    {
        // RN-OS-002: acceptance creates an order. Legacy direct drafts have no acceptance.
        return WorkOrder::query()
            ->where(fn (Builder $orders) => $orders->where('origin', 'proposal')->orWhereNotNull('current_released_revision_id'))
            ->select('tenant_id', 'customer_id')
            ->selectRaw('MAX(operational_status NOT IN (?, ?)) AS in_service', [
                WorkOrderStatus::Cancelled->value, WorkOrderStatus::Completed->value,
            ])->groupBy('tenant_id', 'customer_id');
    }

    private function services(): Builder
    {
        return ServiceExecutionItem::query()->where('status', ExecutionItemStatus::Performed)
            ->select('tenant_id', 'customer_id')->selectRaw('MAX(performed_on) AS last_service_date')
            ->groupBy('tenant_id', 'customer_id');
    }

    private function conditions(): array
    {
        $today = CarbonImmutable::today($this->context->tenant()->timezone);
        $six = $today->subMonthsNoOverflow(6)->toDateString();
        $twelve = $today->subMonthsNoOverflow(12)->toDateString();
        $twentyFour = $today->subMonthsNoOverflow(24)->toDateString();

        return [
            'awaiting_proposal' => ['waiting.customer_id IS NOT NULL', []],
            'in_service' => ['contracts.in_service = 1', []],
            'served' => ['services.last_service_date IS NOT NULL', []],
            'never_hired' => ['contracts.customer_id IS NULL', []],
            'inactive_6_12' => ['services.last_service_date <= ? AND services.last_service_date > ?', [$six, $twelve]],
            'inactive_12_24' => ['services.last_service_date BETWEEN ? AND ?', [$twentyFour, $twelve]],
            'inactive_over_24' => ['services.last_service_date < ?', [$twentyFour]],
        ];
    }
}
