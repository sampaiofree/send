<?php

namespace App\Models\Builders;

use Illuminate\Auth\Access\AuthorizationException;

class DocumentCounterBuilder extends CatalogRecordBuilder
{
    public function update(array $values)
    {
        throw_unless(is_int($values['last_allocated'] ?? null) && $values['last_allocated'] >= 0
            && array_diff(array_keys($values), ['last_allocated', 'updated_at']) === [], AuthorizationException::class);

        $this->where('last_allocated', '<=', $values['last_allocated']);

        return parent::update($values);
    }

    public function touch($column = null)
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
}
