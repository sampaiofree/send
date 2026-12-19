<?php

namespace App\Models;

use App\Models\Concerns\PreservesCustomerRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerLocationSector extends Model
{
    use PreservesCustomerRecord;

    protected $fillable = ['customer_id', 'customer_location_id', 'customer_location_type_id', 'sector_catalog_id'];

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(SectorCatalog::class, 'sector_catalog_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(CustomerLocation::class, 'customer_location_id');
    }
}
