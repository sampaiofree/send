<?php

namespace App\Models\Builders;

use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/** Protect ordinary Eloquent bulk writes as well as individual model saves. */
class TenantBuilder extends Builder
{
    public function update(array $values)
    {
        $this->assertMutableColumns(array_keys($values));

        return parent::update($values);
    }

    public function insert(array $values): bool
    {
        if ($values === []) {
            return true;
        }

        $rows = is_array(reset($values)) ? $values : [$values];

        return $this->toBase()->insert(array_map($this->tenantValues(...), $rows));
    }

    public function insertGetId(array $values, $sequence = null)
    {
        return $this->toBase()->insertGetId($this->tenantValues($values), $sequence);
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        // MySQL can update a conflicting row through ANY unique key.
        // Use an explicit scoped lookup and domain operation instead.
        throw new AuthorizationException;
    }

    public function forceDelete()
    {
        return $this->toBase()->delete();
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        $this->assertMutableColumns([$column, ...array_keys($extra)]);

        return parent::increment($column, $amount, $extra);
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        $this->assertMutableColumns([$column, ...array_keys($extra)]);

        return parent::decrement($column, $amount, $extra);
    }

    public function incrementEach(array $columns, array $extra = [])
    {
        $this->assertMutableColumns([...array_keys($columns), ...array_keys($extra)]);

        return parent::incrementEach($columns, $extra);
    }

    public function decrementEach(array $columns, array $extra = [])
    {
        $this->assertMutableColumns([...array_keys($columns), ...array_keys($extra)]);

        return parent::decrementEach($columns, $extra);
    }

    public function touch($column = null)
    {
        $this->assertMutableColumns(Arr::wrap($column));

        return parent::touch($column);
    }

    public function __call($method, $parameters)
    {
        // These query-builder operations cannot guarantee tenant ownership.
        if (in_array(strtolower($method), [
            'insertorignore', 'insertorignorereturning', 'insertusing',
            'insertorignoreusing', 'updateorinsert', 'truncate', 'updatefrom',
        ], true)) {
            throw new AuthorizationException;
        }

        return parent::__call($method, $parameters);
    }

    private function tenantValues(array $values): array
    {
        $tenantId = app(TenantContext::class)->tenantId();

        if (array_key_exists('tenant_id', $values) && (string) $values['tenant_id'] !== (string) $tenantId) {
            throw new AuthorizationException;
        }

        $values['tenant_id'] = $tenantId;

        return $values;
    }

    protected function assertMutableColumns(array $columns): void
    {
        app(TenantContext::class)->tenantId();

        foreach ($columns as $column) {
            if (! is_string($column) || Str::afterLast($column, '.') === 'tenant_id') {
                throw new AuthorizationException;
            }
        }
    }
}
