<?php

namespace App\Models\Concerns;

use App\Models\Builders\TenantBuilder;
use App\Models\Tenant;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $query) {
            // Resolve at execution time; a booted model outlives many scopes.
            $query->where($query->getModel()->qualifyColumn('tenant_id'), app(TenantContext::class)->tenantId());
        });
    }

    public function newEloquentBuilder($query): TenantBuilder
    {
        return new TenantBuilder($query);
    }

    public function newQueryForRestoration($ids)
    {
        return $this->newQuery()->whereKey($ids);
    }

    public function fill(array $attributes)
    {
        if (array_key_exists('tenant_id', $attributes)) {
            throw new AuthorizationException;
        }

        return parent::fill($attributes);
    }

    public function isFillable($key): bool
    {
        return $key !== 'tenant_id' && parent::isFillable($key);
    }

    public function tenant(): BelongsTo
    {
        if ($this->exists) {
            $this->assertTenantOwnership();
        }

        return $this->belongsTo(Tenant::class);
    }

    protected function getAttributesForInsert()
    {
        $tenantId = app(TenantContext::class)->tenantId();
        $attributes = parent::getAttributesForInsert();

        if (array_key_exists('tenant_id', $attributes) && (string) $attributes['tenant_id'] !== (string) $tenantId) {
            throw new AuthorizationException;
        }

        $this->setAttribute('tenant_id', $tenantId);
        // Eloquent fires created before finishSave syncs the model. Register only the
        // server-validated owner now so observers can safely resolve tenant().
        $this->syncOriginalAttribute('tenant_id');

        return parent::getAttributesForInsert();
    }

    protected function setKeysForSaveQuery($query)
    {
        $this->assertTenantOwnership();

        return parent::setKeysForSaveQuery($query)->where($this->qualifyColumn('tenant_id'), app(TenantContext::class)->tenantId());
    }

    protected function setKeysForSelectQuery($query)
    {
        $this->assertTenantOwnership();

        return parent::setKeysForSelectQuery($query)->where($this->qualifyColumn('tenant_id'), app(TenantContext::class)->tenantId());
    }

    private function assertTenantOwnership(): void
    {
        $tenantId = (string) app(TenantContext::class)->tenantId();

        if ((string) $this->getRawOriginal('tenant_id') !== $tenantId || (string) $this->getAttribute('tenant_id') !== $tenantId) {
            throw new AuthorizationException;
        }
    }
}
