<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use App\Enums\TenantStatus;
use Database\Factories\TenantMembershipFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Identity boundary: membership lookup is explicitly filtered before a tenant context exists. */
class TenantMembership extends Model
{
    /** @use HasFactory<TenantMembershipFactory> */
    use HasFactory;

    protected $table = 'tenant_user';

    protected $fillable = ['status', 'joined_at', 'disabled_at'];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return [
            'status' => MembershipStatus::class,
            'joined_at' => 'immutable_datetime',
            'disabled_at' => 'immutable_datetime',
        ];
    }

    protected function setKeysForSaveQuery($query)
    {
        if ($this->isDirty(['tenant_id', 'user_id'])) {
            throw new AuthorizationException;
        }

        return parent::setKeysForSaveQuery($query);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function roleAssignments(): HasMany
    {
        return $this->hasMany(TenantUserRole::class, 'tenant_user_id');
    }

    public function technicalAuthorizations(): HasMany
    {
        return $this->hasMany(TechnicalAuthorization::class, 'tenant_user_id');
    }

    public function scopeEligibleOwner(Builder $query): Builder
    {
        // Legacy ownership may be identified while the company remains suspended.
        return $query->where('status', MembershipStatus::Active)->whereNull('disabled_at')
            ->whereHas('user', fn (Builder $users) => $users->whereNull('disabled_at')->where('is_platform_admin', false));
    }

    public function scopeOwnerCandidate(Builder $query): Builder
    {
        // A manager-issued password must never grant ownership of a legacy tenant.
        return $query->eligibleOwner()->whereHas('user', fn (Builder $users) => $users->whereNull('initial_password_hash'));
    }

    public function scopeAuthorizedFor(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->getKey())->withActiveAccess();
    }

    public function scopeWithActiveAccess(Builder $query): Builder
    {
        return $query->where('status', MembershipStatus::Active)
            ->whereNull('disabled_at')
            ->whereHas('user', fn (Builder $users) => $users->whereNull('disabled_at'))
            ->whereHas('tenant', fn (Builder $tenants) => $tenants->where('status', TenantStatus::Active));
    }
}
