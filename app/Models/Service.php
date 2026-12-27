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
        'name', 'service_category_id', 'commercial_description', 'billing_unit',
        'execution_modes', 'compatibility_mode', 'default_classification', 'requires_asset',
        'requires_document', 'requires_technical_approval', 'active',
        'recurrence_value', 'recurrence_unit', 'recurrence_source',
    ];

    protected $hidden = ['suggested_price', 'legacy_price_pending', 'classificationPrices', 'default_price'];

    protected function casts(): array
    {
        return [
            'service_category_id' => 'integer',
            'suggested_price' => 'decimal:2',
            'legacy_price_pending' => 'boolean',
            'execution_modes' => ServiceExecutionMode::class,
            'compatibility_mode' => ServiceCompatibility::class,
            'default_classification' => ServiceClassification::class,
            'requires_asset' => 'boolean',
            'requires_document' => 'boolean',
            'requires_technical_approval' => 'boolean',
            'recurrence_value' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function equipmentCompatibility(): ServiceCompatibility
    {
        return $this->compatibility_mode;
    }

    public function soleAssetTypeId(): ?int
    {
        // A suggested type would commit an optional line to physical equipment.
        return $this->requires_asset && $this->equipmentCompatibility() === ServiceCompatibility::Specific && $this->assetTypeLinks->count() === 1
            ? $this->assetTypeLinks->first()->asset_type_id : null;
    }

    public function acceptsAssetType(int $typeId): bool
    {
        return match ($this->equipmentCompatibility()) {
            ServiceCompatibility::All => true,
            ServiceCompatibility::Specific => $this->assetTypeLinks->contains('asset_type_id', $typeId),
        };
    }

    public function assetTypeLinks(): HasMany
    {
        return $this->hasMany(AssetTypeService::class);
    }

    public function documentDefaults(): HasMany
    {
        return $this->hasMany(ServiceDocumentDefault::class);
    }

    public function classificationPrices(): HasMany
    {
        return $this->hasMany(ServiceClassificationPrice::class);
    }

    public function suggestedPriceFor(?string $classification): ?string
    {
        $key = ServiceClassification::tryFrom($classification ?? '');

        return $key === null ? null : $this->classificationPrices->firstWhere('classification', $key)?->suggested_price;
    }
}
