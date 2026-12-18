<?php

namespace App\Models\Builders;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;

class DocumentSequenceBuilder extends CatalogRecordBuilder
{
    protected function assertMutableColumns(array $columns): void
    {
        parent::assertMutableColumns($columns);
        foreach ($columns as $column) {
            throw_if(in_array(Str::afterLast($column, '.'), ['document_type', 'series_key'], true), AuthorizationException::class);
        }
    }
}
