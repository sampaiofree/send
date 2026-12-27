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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'initial_password_hash', 'initial_password_expires_at', 'exclusive_first_access'])]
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
            'initial_password_expires_at' => 'immutable_datetime',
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

    // A temporary password is global. Check all links without exposing another company's data.
    private static function exclusiveAccessQuery(): QueryBuilder
    {
        return DB::table('tenant_user')->whereColumn('tenant_user.user_id', 'users.id')
            ->whereNotExists(DB::table('customer_portal_users')->selectRaw('1')
                ->whereColumn('customer_portal_users.user_id', 'tenant_user.user_id'))
            ->selectRaw('COUNT(*) = 1');
    }

    public function scopeExclusiveForFirstAccess(Builder $query): Builder
    {
        return $query->where(self::exclusiveAccessQuery(), '=', 1);
    }

    public function scopeWithExclusiveFirstAccess(Builder $query): Builder
    {
        return $query->addSelect(['exclusive_first_access' => self::exclusiveAccessQuery()]);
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
