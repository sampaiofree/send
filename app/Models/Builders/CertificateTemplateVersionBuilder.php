<?php

namespace App\Models\Builders;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

class CertificateTemplateVersionBuilder extends Builder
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

    public function __call($method, $parameters)
    {
        if (in_array(strtolower($method), ['insert', 'insertgetid', 'insertorignore', 'insertorignorereturning', 'insertusing', 'insertorignoreusing', 'updateorinsert', 'truncate', 'updatefrom', 'incrementeach', 'decrementeach'], true)) {
            throw new AuthorizationException;
        }

        return parent::__call($method, $parameters);
    }
}
