<?php

namespace App\Providers;

use App\Enums\PermissionKey;
use App\Enums\TechnicalClassification;
use App\Http\Middleware\ResolveTenantContext;
use App\Models\Role;
use App\Models\Service;
use App\Models\TechnicalAuthorization;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\RolePolicy;
use App\Policies\TechnicalAuthorizationPolicy;
use App\Policies\TenantPolicy;
use App\Services\Authorization\PermissionResolver;
use App\Services\Authorization\TechnicalAuthorizationResolver;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        Auth::provider('active-eloquent', function ($app, array $config) {
            return (new EloquentUserProvider($app['hash'], $config['model']))
                ->withQuery(fn (Builder $query) => $query->whereNull('disabled_at'));
        });

        Gate::policy(Tenant::class, TenantPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(TechnicalAuthorization::class, TechnicalAuthorizationPolicy::class);

        foreach (PermissionKey::cases() as $permission) {
            if ($permission === PermissionKey::CertificatesApprove) {
                continue;
            }

            Gate::define($permission->value, fn (User $actor) => app(PermissionResolver::class)->allows($actor, $permission));
        }

        // Approval has two independent requirements and fails closed when
        // the service or the effective classification is missing.
        Gate::define(PermissionKey::CertificatesApprove->value,
            fn (User $actor, ?Service $service = null, ?TechnicalClassification $classification = null) => $service !== null && $classification !== null
                && app(PermissionResolver::class)->allows($actor, PermissionKey::CertificatesApprove)
                && app(TechnicalAuthorizationResolver::class)->current($actor, $service, $classification) !== null
        );

        Livewire::addPersistentMiddleware([ResolveTenantContext::class]);
    }
}
