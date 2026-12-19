<?php

namespace App\Models;

use App\Enums\CustomerLocationType as Classification;
use App\Models\Concerns\PreservesCatalogRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerLocationType extends Model
{
    use PreservesCatalogRecord;

    protected $fillable = ['name', 'code', 'type', 'active'];

    protected function casts(): array
    {
        return ['type' => Classification::class, 'active' => 'boolean'];
    }

    public function locations(): HasMany
    {
        return $this->hasMany(CustomerLocation::class);
    }

    public function sectors(): HasMany
    {
        return $this->hasMany(SectorCatalog::class);
    }
}
