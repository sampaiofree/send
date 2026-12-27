<?php

namespace App\Models\Builders;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Tenant records are global. Only DefineTenantOwner performs the conditional ownership write. */
final class CompanyBuilder extends Builder
{
    private const PROTECTED_COLUMNS = ['owner_membership_id', 'certificate_approval_mode', 'certificate_approval_version'];

    public function update(array $values)
    {
        foreach (array_keys($values) as $column) {
            throw_if(in_array(Str::afterLast($column, '.'), self::PROTECTED_COLUMNS, true), AuthorizationException::class);
        }

        return parent::update($values);
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        $rows = is_array(reset($values)) ? $values : [$values];
        foreach ($rows as $row) {
            throw_if(array_intersect(self::PROTECTED_COLUMNS, array_keys($row)) !== [], AuthorizationException::class);
        }
        throw_if(array_intersect(self::PROTECTED_COLUMNS, [...(array) $update, ...array_keys((array) $update)]) !== [], AuthorizationException::class);

        return parent::upsert($values, $uniqueBy, $update);
    }
}
