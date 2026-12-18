<?php

namespace App\Models;

use App\Enums\DocumentNumberSource;
use App\Enums\DocumentNumberState;
use App\Enums\DocumentType;
use App\Models\Builders\DocumentNumberBuilder;
use App\Models\Concerns\PreservesCatalogRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentNumber extends Model
{
    use PreservesCatalogRecord {
        setKeysForSaveQuery as private setCatalogKeysForSaveQuery;
    }

    protected $fillable = [
        'document_type', 'period_key', 'counter_value', 'display_number', 'normalized_number',
        'format_snapshot', 'source', 'reserved_by_membership_id', 'reserved_at', 'state', 'request_key',
    ];

    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'period_key' => 'integer',
            'counter_value' => 'integer',
            'format_snapshot' => 'array',
            'source' => DocumentNumberSource::class,
            'reserved_at' => 'immutable_datetime',
            'state' => DocumentNumberState::class,
        ];
    }

    public function newEloquentBuilder($query): DocumentNumberBuilder
    {
        return new DocumentNumberBuilder($query);
    }

    protected function setKeysForSaveQuery($query)
    {
        throw_if(array_diff(array_keys($this->getDirty()), ['state', 'updated_at']) !== []
            || $this->getOriginal('state') !== DocumentNumberState::Reserved
            || ! in_array($this->state, [DocumentNumberState::Assigned, DocumentNumberState::Abandoned], true), AuthorizationException::class);

        return $this->setCatalogKeysForSaveQuery($query);
    }

    public function sequence(): BelongsTo
    {
        return $this->belongsTo(DocumentSequence::class, 'sequence_id');
    }

    public function reservedBy(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'reserved_by_membership_id');
    }
}
