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

    public const FIELDS = ['service_id', 'asset_id', 'asset_type_id', 'quantity', 'measurement_range', 'tag', 'calibration_points', 'execution_location', 'description', 'notes'];

    protected $fillable = ['customer_id', ...self::FIELDS];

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
