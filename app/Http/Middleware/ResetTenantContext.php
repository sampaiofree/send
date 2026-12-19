<?php

namespace App\Http\Middleware;

use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;

final class ResetTenantContext
{
    public function __construct(private TenantContext $context, private PermissionResolver $permissions) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $this->context->clear();
        $this->permissions->endListRender();

        try {
            return $next($request);
        } finally {
            $this->permissions->endListRender();
            $this->context->clear();
        }
    }
}
