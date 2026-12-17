<?php

namespace App\Models\Concerns;

use App\Models\Builders\CustomerRecordBuilder;
use Illuminate\Auth\Access\AuthorizationException;

trait PreservesCustomerRecord
{
    use BelongsToTenant {
        setKeysForSaveQuery as private setTenantKeysForSaveQuery;
    }

    public function newEloquentBuilder($query): CustomerRecordBuilder
    {
        return new CustomerRecordBuilder($query);
    }

    protected function setKeysForSaveQuery($query)
    {
        throw_if($this->isDirty(['id', 'customer_id']), AuthorizationException::class);

        return $this->setTenantKeysForSaveQuery($query);
    }

    public function delete()
    {
        throw new AuthorizationException;
    }
}
