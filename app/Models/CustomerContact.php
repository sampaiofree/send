<?php

namespace App\Models;

use App\Models\Concerns\PreservesCustomerRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerContact extends Model
{
    use PreservesCustomerRecord;

    protected $fillable = ['name', 'position', 'email', 'phone', 'notes'];

    protected $attributes = ['active' => true, 'is_primary' => false];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'is_primary' => 'boolean'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
