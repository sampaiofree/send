<?php

namespace App\Http\Middleware;

use App\Services\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;

final class ResetTenantContext
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $this->context->clear();

        try {
            return $next($request);
        } finally {
            $this->context->clear();
        }
    }
}
