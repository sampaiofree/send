<?php

namespace App\Models\Builders;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Tenant records are global. Only DefineTenantOwner performs the conditional ownership write. */
final class CompanyBuilder extends Builder
{
    public function update(array $values)
    {
        foreach (array_keys($values) as $column) {
            throw_if(Str::afterLast($column, '.') === 'owner_membership_id', AuthorizationException::class);
        }

        return parent::update($values);
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        $rows = is_array(reset($values)) ? $values : [$values];
        foreach ($rows as $row) {
            throw_if(array_key_exists('owner_membership_id', $row), AuthorizationException::class);
        }
        throw_if(in_array('owner_membership_id', (array) $update, true)
            || array_key_exists('owner_membership_id', (array) $update), AuthorizationException::class);

        return parent::upsert($values, $uniqueBy, $update);
    }
}
