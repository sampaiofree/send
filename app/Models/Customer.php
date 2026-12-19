<?php

namespace App\Models;

use App\Enums\CustomerPersonType;
use App\Models\Concerns\PreservesCustomerRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use PreservesCustomerRecord;

    protected $fillable = ['person_type', 'legal_name', 'trade_name', 'tax_id', 'email', 'phones', 'notes'];

    protected $attributes = ['active' => true, 'next_location_number' => 1];

    protected $hidden = ['next_location_number'];

    protected function casts(): array
    {
        return ['person_type' => CustomerPersonType::class, 'phones' => 'array', 'active' => 'boolean'];
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(CustomerLocation::class);
    }

    public function portalUsers(): HasMany
    {
        return $this->hasMany(CustomerPortalUser::class);
    }

    public function portalInvites(): HasMany
    {
        return $this->hasMany(CustomerPortalInvite::class);
    }

    public function primaryLocation(): BelongsTo
    {
        return $this->belongsTo(CustomerLocation::class, 'primary_location_id');
    }
}
