<?php

namespace App\Models;

use App\Enums\TenantStatus;
use Database\Factories\TenantFactory;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model implements HasName
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    protected $fillable = [
        'slug', 'legal_name', 'trade_name', 'tax_id', 'email', 'phone', 'address', 'timezone', 'status',
    ];

    protected $attributes = ['status' => 'active', 'next_customer_number' => 1, 'next_asset_number' => 1];

    protected $hidden = ['next_customer_number', 'next_asset_number'];

    protected function casts(): array
    {
        return ['address' => 'array', 'status' => TenantStatus::class];
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMembership::class);
    }

    public function administratorInvites(): HasMany
    {
        return $this->hasMany(AdministratorInvite::class);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getFilamentName(): string
    {
        return $this->trade_name ?: $this->legal_name;
    }
}
