<?php

namespace App\Models;

use App\Enums\TenantStatus;
use App\Models\Builders\CompanyBuilder;
use Database\Factories\TenantFactory;
use Filament\Models\Contracts\HasName;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model implements HasName
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    protected $fillable = [
        'slug', 'legal_name', 'trade_name', 'tax_id', 'state_registration', 'email', 'phone', 'website', 'address', 'timezone', 'status',
    ];

    protected $attributes = ['certificate_approval_mode' => 'profile', 'certificate_approval_version' => 1, 'status' => 'active', 'next_customer_number' => 1, 'next_asset_number' => 1];

    protected $hidden = ['next_customer_number', 'next_asset_number'];

    protected function casts(): array
    {
        return ['setup_required_since' => 'datetime', 'numbering_confirmed_at' => 'datetime', 'certificate_approval_version' => 'integer', 'service_case_format' => 'array', 'address' => 'array', 'status' => TenantStatus::class];
    }

    public function newEloquentBuilder($query): CompanyBuilder
    {
        return new CompanyBuilder($query);
    }

    protected static function booted(): void
    {
        static::saving(function (Tenant $tenant): void {
            if ($tenant->isDirty('owner_membership_id')) {
                throw new AuthorizationException;
            }
        });
    }

    public function usesProfileCertificateApproval(): bool
    {
        return $this->certificate_approval_mode === 'profile';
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
