<?php

namespace App\Models\Builders;

use Illuminate\Auth\Access\AuthorizationException;

/** Technical grants are preserved; only a first revocation can change them. */
class TechnicalAuthorizationBuilder extends TenantBuilder
{
    public function update(array $values)
    {
        if (! isset($values['revoked_at']) || array_diff(array_keys($values), ['revoked_at', 'updated_at']) !== []) {
            throw new AuthorizationException;
        }

        $this->whereNull('revoked_at');

        return parent::update($values);
    }

    public function delete()
    {
        throw new AuthorizationException;
    }

    public function forceDelete()
    {
        throw new AuthorizationException;
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        throw new AuthorizationException;
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw new AuthorizationException;
    }

    public function incrementEach(array $columns, array $extra = [])
    {
        throw new AuthorizationException;
    }

    public function decrementEach(array $columns, array $extra = [])
    {
        throw new AuthorizationException;
    }

    public function touch($column = null)
    {
        throw new AuthorizationException;
    }
}
