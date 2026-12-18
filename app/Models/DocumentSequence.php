<?php

namespace App\Models;

use App\Enums\DocumentType;
use App\Enums\DocumentYearFormat;
use App\Enums\IssuanceScope;
use App\Models\Builders\DocumentSequenceBuilder;
use App\Models\Concerns\PreservesCatalogRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentSequence extends Model
{
    use PreservesCatalogRecord;

    protected $fillable = ['document_type', 'series_key', 'prefix', 'suffix', 'year_format', 'reset_annually', 'padding', 'initial_counter', 'active'];

    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'issuance_scope' => IssuanceScope::class,
            'issuance_paused' => 'boolean',
            'year_format' => DocumentYearFormat::class,
            'reset_annually' => 'boolean',
            'padding' => 'integer',
            'initial_counter' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function newEloquentBuilder($query): DocumentSequenceBuilder
    {
        return new DocumentSequenceBuilder($query);
    }

    public function counters(): HasMany
    {
        return $this->hasMany(DocumentSequenceCounter::class, 'sequence_id');
    }

    public function numbers(): HasMany
    {
        return $this->hasMany(DocumentNumber::class, 'sequence_id');
    }
}
