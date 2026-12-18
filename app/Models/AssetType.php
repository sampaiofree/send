<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssetType extends Model
{
    use BelongsToTenant;

    protected $fillable = ['name', 'description', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(AssetTypeVersion::class, 'current_version_id');
    }

    public function serviceLinks(): HasMany
    {
        return $this->hasMany(AssetTypeService::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(AssetTypeVersion::class);
    }
}
