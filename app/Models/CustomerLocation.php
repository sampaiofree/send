<?php

namespace App\Models;

use App\Enums\CustomerLocationType;
use App\Models\Concerns\PreservesCustomerRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerLocation extends Model
{
    use PreservesCustomerRecord;

    protected $fillable = ['code', 'name', 'type', 'address', 'notes'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['type' => CustomerLocationType::class, 'address' => 'array', 'active' => 'boolean'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
