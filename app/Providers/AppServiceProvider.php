<?php

namespace App\Providers;

use App\Http\Middleware\ResolveTenantContext;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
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

        Livewire::addPersistentMiddleware([ResolveTenantContext::class]);
    }
}
