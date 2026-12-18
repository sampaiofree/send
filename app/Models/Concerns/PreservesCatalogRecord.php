<?php

namespace App\Models\Concerns;

use App\Models\Builders\CatalogRecordBuilder;
use Illuminate\Auth\Access\AuthorizationException;

trait PreservesCatalogRecord
{
    use BelongsToTenant {
        setKeysForSaveQuery as private setTenantKeysForSaveQuery;
    }

    public function newEloquentBuilder($query): CatalogRecordBuilder
    {
        return new CatalogRecordBuilder($query);
    }

    protected function setKeysForSaveQuery($query)
    {
        throw_if($this->isDirty(['id', 'code']), AuthorizationException::class);

        return $this->setTenantKeysForSaveQuery($query);
    }

    public function delete()
    {
        throw new AuthorizationException;
    }
}
