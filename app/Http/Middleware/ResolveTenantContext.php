<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;

final class ResolveTenantContext
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $selection = $request->route('tenant');
        abort_unless($selection instanceof Tenant || (is_string($selection) && $selection !== ''), 403);

        $this->context->activate($actor, $selection);

        // Livewire replays persistent middleware before hydration. The outer
        // HTTP middleware clears the context after the entire request.
        return $next($request);
    }
}
