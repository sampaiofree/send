<?php

namespace App\Models;

use App\Enums\CustomerLocationType;
use App\Models\Concerns\PreservesCustomerRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerLocation extends Model
{
    use PreservesCustomerRecord;

    protected $fillable = ['name', 'type', 'type_name', 'address', 'notes', 'external_code', 'vessel_type', 'imo_number', 'responsible_name', 'phone', 'email'];

    protected $attributes = ['active' => true];

    protected $hidden = ['legacy_customer_location_type_id'];

    protected function casts(): array
    {
        return ['type' => CustomerLocationType::class, 'address' => 'array', 'active' => 'boolean'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
