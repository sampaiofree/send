<?php

namespace App\Models;

use App\Models\Builders\CustomerRequestBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerRequestItem extends Model
{
    use BelongsToTenant;

    public function newEloquentBuilder($query): CustomerRequestBuilder
    {
        return new CustomerRequestBuilder($query);
    }

    public $timestamps = false;

    public const FIELDS = ['asset_type_version_id', 'equipment_data', 'service_id', 'asset_id', 'asset_type_id', 'quantity', 'measurement_range', 'tag', 'calibration_points', 'execution_location', 'description', 'notes'];

    public const PRICES = ['suggested_price', 'negotiated_price'];

    protected $hidden = self::PRICES;

    protected $fillable = ['customer_id', 'equipment_label', ...self::FIELDS, ...self::PRICES];

    protected function casts(): array
    {
        return ['equipment_data' => 'array', 'suggested_price' => 'decimal:2', 'negotiated_price' => 'decimal:2'];
    }

    public function schemaVersion(): BelongsTo
    {
        return $this->belongsTo(AssetTypeVersion::class, 'asset_type_version_id');
    }

    public function reportedFields(): array
    {
        $values = $this->equipment_data ?? [];
        $rows = [];
        foreach ($this->schemaVersion?->requestFields() ?? [] as $field) {
            if (! isset($values[$field['key']])) {
                continue;
            }
            $value = $values[$field['key']];
            $display = match ($field['type']) {
                'boolean' => $value ? 'Sim' : 'Não',
                'date' => implode('/', array_reverse(explode('-', $value))),
                'decimal' => str_replace('.', ',', $value),
                default => $value,
            };
            $rows[] = [$field['label'], trim($display.' '.($field['unit'] ?? ''))];
        }

        return $rows;
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->select(['services.id', 'services.name']);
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
