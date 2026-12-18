<?php

namespace App\Models\Builders;

use App\Enums\DocumentNumberState;
use Illuminate\Auth\Access\AuthorizationException;

class DocumentNumberBuilder extends CatalogRecordBuilder
{
    public function update(array $values)
    {
        throw_unless(in_array($values['state'] ?? null, [DocumentNumberState::Assigned->value, DocumentNumberState::Abandoned->value], true)
            && array_diff(array_keys($values), ['state', 'updated_at']) === [], AuthorizationException::class);

        $this->where('state', DocumentNumberState::Reserved->value);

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
