<?php

namespace App\Http\Middleware;

use App\Models\Role;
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
        $this->context->resumeMode();
        if ($this->context->actingRoleId() !== null && $request->isMethod('GET') && $request->is('app/*/*')
            && ! $request->hasHeader('X-Livewire') && ! Role::whereKey($this->context->actingRoleId())->where('active', true)->exists()) {
            return redirect('/app/'.$this->context->tenant()->slug);
        }
        if ($this->context->isOwner() && $request->routeIs('private-files.upload')) {
            abort_unless($request->header('X-Acting-Mode') === $this->context->modeStamp(), 409);
        }

        // Livewire replays persistent middleware before hydration. The outer
        // HTTP middleware clears the context after the entire request.
        return $next($request);
    }
}
