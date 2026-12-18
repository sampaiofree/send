<?php

namespace App\Models;

use App\Enums\ServiceClassification;
use App\Enums\ServiceCompatibility;
use App\Enums\ServiceExecutionMode;
use App\Models\Concerns\PreservesCatalogRecord;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory, PreservesCatalogRecord;

    protected $fillable = [
        'name', 'service_category_id', 'commercial_description', 'suggested_price', 'billing_unit',
        'execution_modes', 'compatibility_mode', 'default_classification', 'requires_asset',
        'requires_document', 'requires_technical_approval', 'active',
    ];

    protected function casts(): array
    {
        return [
            'service_category_id' => 'integer',
            'suggested_price' => 'decimal:2',
            'execution_modes' => ServiceExecutionMode::class,
            'compatibility_mode' => ServiceCompatibility::class,
            'default_classification' => ServiceClassification::class,
            'requires_asset' => 'boolean',
            'requires_document' => 'boolean',
            'requires_technical_approval' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function acceptsAssetType(int $typeId): bool
    {
        return $this->compatibility_mode === ServiceCompatibility::All
            || $this->assetTypeLinks->contains('asset_type_id', $typeId);
    }

    public function assetTypeLinks(): HasMany
    {
        return $this->hasMany(AssetTypeService::class);
    }

    public function documentDefaults(): HasMany
    {
        return $this->hasMany(ServiceDocumentDefault::class);
    }
}
