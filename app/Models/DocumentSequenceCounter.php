<?php

namespace App\Models;

use App\Models\Builders\DocumentCounterBuilder;
use App\Models\Concerns\PreservesCatalogRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentSequenceCounter extends Model
{
    use PreservesCatalogRecord {
        setKeysForSaveQuery as private setCatalogKeysForSaveQuery;
    }

    protected $fillable = ['period_key', 'last_allocated', 'archive_limit'];

    protected function casts(): array
    {
        return ['period_key' => 'integer', 'last_allocated' => 'integer', 'archive_limit' => 'integer'];
    }

    public function newEloquentBuilder($query): DocumentCounterBuilder
    {
        return new DocumentCounterBuilder($query);
    }

    protected function setKeysForSaveQuery($query)
    {
        throw_if($this->isDirty(['sequence_id', 'period_key']) || $this->last_allocated < $this->getOriginal('last_allocated'), AuthorizationException::class);

        return $this->setCatalogKeysForSaveQuery($query);
    }

    public function sequence(): BelongsTo
    {
        return $this->belongsTo(DocumentSequence::class, 'sequence_id');
    }
}
