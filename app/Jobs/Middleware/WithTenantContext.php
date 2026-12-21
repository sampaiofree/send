<?php

namespace App\Jobs\Middleware;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Closure;

final class WithTenantContext
{
    public function __construct(private int $tenantId, private int $actorId, private ?int $actingRoleId = null) {}

    public function handle(object $job, Closure $next): mixed
    {
        $context = app(TenantContext::class);
        $context->clear();

        try {
            $context->activate(User::query()->findOrFail($this->actorId), Tenant::query()->findOrFail($this->tenantId), $this->actingRoleId);

            return $next($job);
        } finally {
            $context->clear();
        }
    }
}
