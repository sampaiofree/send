<?php

namespace App\Models\Builders;

use Illuminate\Auth\Access\AuthorizationException;

class AssetTypeVersionBuilder extends TenantBuilder
{
    protected function assertMutableColumns(array $columns): void
    {
        throw new AuthorizationException;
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
