<?php

namespace App\Models;

use App\Enums\SpecificationType;
use App\Models\Builders\CustomerRequestBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerRequestItem extends Model
{
    use BelongsToTenant;

    public function newEloquentBuilder($query): CustomerRequestBuilder
    {
        return new CustomerRequestBuilder($query);
    }

    public $timestamps = false;

    public const FIELDS = ['planned_mode', 'asset_type_version_id', 'equipment_data', 'service_id', 'asset_id', 'asset_type_id', 'quantity', 'measurement_range', 'calibration_points', 'customer_location_id', 'description', 'notes'];

    public const PRICES = ['suggested_price', 'negotiated_price'];

    protected $hidden = ['tag', ...self::PRICES];

    protected $fillable = ['customer_id', 'equipment_label', 'classification_hint', ...self::FIELDS, ...self::PRICES];

    public function equipmentLinks(): HasMany
    {
        return $this->hasMany(ServiceItemAsset::class, 'item_id')->where('item_type', static::class)->where('active', true);
    }

    protected function casts(): array
    {
        return ['equipment_data' => 'array', 'suggested_price' => 'decimal:2', 'negotiated_price' => 'decimal:2'];
    }

    public function proposalPricing(?Service $service): array
    {
        $same = $service && $service->id === $this->service_id;
        $classification = $same ? $this->classification_hint : null;
        $reference = $classification ? ($this->suggested_price ?? $service->suggestedPriceFor($classification)) : null;

        return [
            'service_id' => $same ? $service->id : null,
            'classification_hint' => $classification,
            'suggested_price' => $reference,
            // Unclassified legacy prices remain available for review as manual amounts.
            'unit_price' => $same ? ($this->negotiated_price ?? $this->suggested_price ?? $reference) : null,
            'price_source' => $reference !== null && $this->negotiated_price === null ? 'automatic' : 'manual',
        ];
    }

    public function schemaVersion(): BelongsTo
    {
        return $this->belongsTo(AssetTypeVersion::class, 'asset_type_version_id');
    }

    /** @return array{0: ?string, 1: ?string} Type and identification as recorded by RequestEquipment. */
    public function equipmentLabels(): array
    {
        if (! $this->asset_id) {
            return [$this->equipment_label ?? $this->assetType?->name, null];
        }

        // The immutable internal code separates the type from the asset, even if the type contains " · ".
        if ($this->equipment_label && $this->asset) {
            $separator = strpos($this->equipment_label, ' · '.$this->asset->internal_code);
            if ($separator !== false) {
                return [substr($this->equipment_label, 0, $separator), substr($this->equipment_label, $separator + strlen(' · '))];
            }
        }

        $legacy = $this->asset?->only('internal_code', 'name', 'tag', 'serial_number') ?? [];

        return [null, $this->equipment_label ?? (implode(' · ', array_filter($legacy, filled(...))) ?: null)];
    }

    public function reportedFields(): array
    {
        $values = $this->equipment_data ?? [];
        $rows = [];
        foreach ($this->schemaVersion?->requestFields(originalLabels: true) ?? [] as $field) {
            if (! isset($values[$field['key']])) {
                continue;
            }
            $value = $values[$field['key']];
            $display = match ($field['type']) {
                'boolean' => $value ? 'Sim' : 'Não',
                'date' => implode('/', array_reverse(explode('-', $value))),
                'decimal' => str_replace('.', ',', $value),
                'range' => SpecificationType::formatRange($value),
                default => $value,
            };
            $rows[] = [$field['label'], trim($display.' '.($field['unit'] ?? ''))];
        }

        return $rows;
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(CustomerLocation::class, 'customer_location_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->select(['services.id', 'services.name', 'services.execution_modes']);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function assetType(): BelongsTo
    {
        return $this->belongsTo(AssetType::class);
    }
}
