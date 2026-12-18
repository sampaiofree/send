<?php

namespace App\Models;

use App\Enums\ServiceClassification;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceDocumentDefault extends Model
{
    use BelongsToTenant;

    protected $fillable = ['classification', 'document_kind', 'generation_mode', 'template_key'];

    protected function casts(): array
    {
        return ['classification' => ServiceClassification::class];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
