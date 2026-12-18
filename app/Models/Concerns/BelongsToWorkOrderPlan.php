<?php

namespace App\Models\Concerns;

use App\Models\Builders\WorkOrderBuilder;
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
        throw_if(in_array($this->getRawOriginal('operational_status'), ['open', 'in_progress'], true) || $this->getRawOriginal('status') === 'released' || $this->getRawOriginal('planning_snapshot') !== null, AuthorizationException::class);

        return $this->tenantKeys($query);
    }
}
