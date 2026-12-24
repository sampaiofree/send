<?php

namespace App\Models\Concerns;

use App\Models\Builders\WorkOrderBuilder;
use App\Models\OperationalAuthorization;
use App\Models\WorkOrderRevision;
use App\Models\WorkOrderRevisionDiscrepancy;
use App\Models\WorkOrderRevisionItem;
use Illuminate\Auth\Access\AuthorizationException;

trait BelongsToWorkOrderPlan
{
    use BelongsToTenant {
        setKeysForSaveQuery as private tenantKeys;
    }

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }

    public function newEloquentBuilder($query): WorkOrderBuilder
    {
        return new WorkOrderBuilder($query);
    }

    protected function setKeysForSaveQuery($query)
    {
        throw_if($this instanceof OperationalAuthorization || in_array($this->getRawOriginal('operational_status'), ['awaiting_opening', 'open', 'in_progress', 'completed', 'cancelled'], true) || ($this instanceof WorkOrderRevision && $this->getRawOriginal('status') !== 'draft') || $this->getRawOriginal('planning_snapshot') !== null, AuthorizationException::class);
        if ($this instanceof WorkOrderRevisionItem || $this instanceof WorkOrderRevisionDiscrepancy) {
            throw_unless(WorkOrderRevision::query()->whereKey($this->getRawOriginal('work_order_revision_id'))->where('status', 'draft')->exists(), AuthorizationException::class);
        }

        return $this->tenantKeys($query);
    }
}
