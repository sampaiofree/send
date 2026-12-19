<?php

namespace App\Models\Builders;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;

class AssetBuilder extends TenantBuilder
{
    protected function assertMutableColumns(array $columns): void
    {
        parent::assertMutableColumns($columns);
        foreach ($columns as $column) {
            throw_if(in_array(Str::afterLast($column, '.'), ['id', 'internal_code', 'customer_id'], true), AuthorizationException::class);
        }
    }

    public function delete()
    {
        throw new AuthorizationException;
    }

    public function forceDelete()
    {
        throw new AuthorizationException;
    }
}
