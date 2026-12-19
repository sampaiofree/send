<?php

namespace App\Models;

use App\Models\Concerns\PreservesCatalogRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SectorCatalog extends Model
{
    use PreservesCatalogRecord;

    protected $table = 'sector_catalog';

    protected $fillable = ['name', 'customer_location_type_id', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function locationType(): BelongsTo
    {
        return $this->belongsTo(CustomerLocationType::class, 'customer_location_type_id');
    }

    public function locationLinks(): HasMany
    {
        return $this->hasMany(CustomerLocationSector::class);
    }
}
