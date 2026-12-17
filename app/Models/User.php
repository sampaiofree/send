<?php

namespace App\Models;

use App\Enums\PermissionKey;
use App\Services\Authorization\PermissionResolver;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasTenants
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['is_platform_admin' => false];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
            'disabled_at' => 'immutable_datetime',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value) => Str::lower(trim($value)));
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMembership::class);
    }

    public function hasPermission(PermissionKey $permission): bool
    {
        return app(PermissionResolver::class)->allows($this, $permission);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => self::query()->whereKey($this->getKey())->whereNull('disabled_at')->where('is_platform_admin', true)->exists(),
            'app' => TenantMembership::query()->authorizedFor($this)->exists(),
            default => false,
        };
    }

    public function getTenants(Panel $panel): Collection
    {
        if ($panel->getId() !== 'app') {
            return collect();
        }

        return TenantMembership::query()->authorizedFor($this)->with('tenant')->get()->pluck('tenant');
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $tenant instanceof Tenant && TenantMembership::query()
            ->authorizedFor($this)->where('tenant_id', $tenant->getKey())->exists();
    }
}
