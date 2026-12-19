<?php

namespace App\Models;

use App\Enums\CustomerLocationType as Classification;
use App\Models\Concerns\PreservesCustomerRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerLocation extends Model
{
    use PreservesCustomerRecord;

    protected $fillable = ['name', 'type', 'customer_location_type_id', 'address', 'notes', 'external_code', 'vessel_type', 'imo_number', 'responsible_name', 'phone', 'email'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['type' => Classification::class, 'address' => 'array', 'active' => 'boolean'];
    }

    public function locationType(): BelongsTo
    {
        return $this->belongsTo(CustomerLocationType::class, 'customer_location_type_id');
    }

    public function sectors(): HasMany
    {
        return $this->hasMany(CustomerLocationSector::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
