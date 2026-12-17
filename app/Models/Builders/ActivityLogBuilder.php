<?php

namespace App\Models\Builders;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/** Application read projection; ActivityRecorder uses an explicit append operation. */
class ActivityLogBuilder extends Builder
{
    public function update(array $values)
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

    public function upsert(array $values, $uniqueBy, $update = null)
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

    public function __call($method, $parameters)
    {
        if (in_array(strtolower($method), ['insert', 'insertgetid', 'insertorignore', 'insertusing', 'insertorignoreusing', 'insertorignorereturning', 'updateorinsert', 'updatefrom', 'truncate'], true)) {
            throw new AuthorizationException;
        }

        return parent::__call($method, $parameters);
    }
}
