<?php

namespace App\Models\Builders;

use App\Models\OperationalAuthorization;
use App\Models\WorkOrder;
use App\Models\WorkOrderRevision;
use App\Models\WorkOrderRevisionItem;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;

final class WorkOrderBuilder extends TenantBuilder
{
    protected function assertMutableColumns(array $columns): void
    {
        parent::assertMutableColumns($columns);
        $columns = array_map(fn ($column) => Str::afterLast($column, '.'), $columns);
        throw_if(array_intersect($columns, ['id', 'customer_id', 'work_order_id', 'work_order_revision_id', 'lineage_key', 'created_by_membership_id']), AuthorizationException::class);
        // Group existing OR conditions before applying the draft-only predicate.
        $this->callScope(fn () => match ($this->model::class) {
            WorkOrder::class => $this->where('operational_status', 'draft'),
            WorkOrderRevision::class => $this->where('status', 'draft'),
            WorkOrderRevisionItem::class => $this->whereIn('work_order_revision_id', WorkOrderRevision::query()->select('id')->where('status', 'draft')),
            OperationalAuthorization::class => throw new AuthorizationException,
        });
    }

    public function markInProgress(): int
    {
        throw_unless($this->model instanceof WorkOrder, AuthorizationException::class);

        return $this->where('operational_status', 'open')
            ->where(fn ($query) => $query->whereHas('executions', fn ($q) => $q->whereNotNull('started_at'))
                ->orWhereHas('executionItems', fn ($q) => $q->whereIn('status', ['in_progress', 'performed', 'not_performed', 'interrupted'])))
            ->toBase()->update(['operational_status' => 'in_progress', 'updated_at' => now('UTC')]);
    }

    public function delete()
    {
        throw_unless($this->model instanceof WorkOrderRevisionItem, AuthorizationException::class);
        $this->assertMutableColumns([]);

        return parent::delete();
    }

    public function forceDelete()
    {
        throw new AuthorizationException;
    }

    public function insert(array $values): bool
    {
        throw new AuthorizationException;
    }

    public function insertGetId(array $values, $sequence = null)
    {
        if ($this->model instanceof WorkOrderRevisionItem || $this->model instanceof OperationalAuthorization) {
            throw_unless(WorkOrderRevision::query()->where('status', 'draft')->lockForUpdate()->find($values['work_order_revision_id'] ?? null), AuthorizationException::class);
        }

        return parent::insertGetId($values, $sequence);
    }
}
