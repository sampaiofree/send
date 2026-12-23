<?php

namespace App\Models;

use App\Enums\ServiceClassification;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceClassificationPrice extends Model
{
    use BelongsToTenant;

    protected $fillable = ['classification', 'suggested_price'];

    protected function casts(): array
    {
        return [
            'classification' => ServiceClassification::class,
            'suggested_price' => 'decimal:2',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
