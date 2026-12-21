<?php

namespace App\Services\Authorization;

use App\Models\Tenant;
use App\Services\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Facades\DB;

final class AuthorizationTransaction
{
    public function __construct(private TenantContext $context) {}

    public function run(Closure $action): mixed
    {
        return DB::transaction(function () use ($action) {
            // Serialize permission and technical-authorization mutations for
            // the tenant; authorization is rechecked inside this transaction.
            $tenant = Tenant::query()->whereKey($this->context->tenantId())->lockForUpdate()->firstOrFail();
            $this->context->membership()->setRelation('tenant', $tenant);

            return $action();
        });
    }
}
