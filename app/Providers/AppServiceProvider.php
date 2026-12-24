<?php

namespace App\Providers;

use App\Enums\PermissionKey;
use App\Enums\TechnicalClassification;
use App\Http\Controllers\PublicCertificateVerificationController;
use App\Http\Controllers\SharedProposalController;
use App\Http\Middleware\ResolveTenantContext;
use App\Models\Customer;
use App\Models\Role;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\StoredFile;
use App\Models\TechnicalAuthorization;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\CustomerPolicy;
use App\Policies\RolePolicy;
use App\Policies\ServicePolicy;
use App\Policies\StoredFilePolicy;
use App\Policies\TechnicalAuthorizationPolicy;
use App\Policies\TenantPolicy;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\PermissionResolver;
use App\Services\Authorization\TechnicalAuthorizationResolver;
use App\Services\Integrations\CommunicationQueue;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Form;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\VerticalAlignment;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobPopping;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(PermissionResolver::class);
    }

    public function boot(): void
    {
        Event::listen(JobPopping::class, CommunicationQueue::recordPoll(...));

        RateLimiter::for('shared-proposal', fn (Request $request) => Limit::perMinute(30)->by($request->ip())
            ->response(fn (Request $request, array $headers) => SharedProposalController::unavailable(429, $headers)));

        RateLimiter::for('certificate-verification', fn (Request $request) => Limit::perMinute(30)->by($request->ip())
            ->response(fn (Request $request, array $headers) => PublicCertificateVerificationController::render(null, 429, $headers)));

        Notification::configureUsing(function (Notification $notification): void {
            $notification
                ->info()
                ->duration(fn () => in_array($notification->getStatus(), ['danger', 'warning'], true) ? 'persistent' : 4000)
                ->color(fn () => $notification->getStatus() ?? 'info');
        });
        Notifications::alignment(Alignment::Right);
        Notifications::verticalAlignment(VerticalAlignment::Start);

        Form::configureUsing(fn (Form $form) => $form->extraAttributes(['novalidate' => true], merge: true));

        Action::configureUsing(function (Action $parent): void {
            if ($parent->getName() === 'cancel') {
                $parent->extraAttributes(fn () => $parent->shouldClose() ? [] : ['data-cancel-form' => true], merge: true);
            }

            $parent->extraModalWindowAttributes(fn () => $parent->hasFormWrapper() ? ['novalidate' => true] : [], merge: true);
            $parent->modalSubmitAction(fn (Action $action) => $parent->isConfirmationRequired()
                ? $action->color($parent->getColor() === 'danger' ? 'danger' : 'primary')
                    ->extraAttributes(['wire:loading.attr' => 'disabled'], merge: true)
                : $action);
        });

        Auth::provider('active-eloquent', function ($app, array $config) {
            return (new EloquentUserProvider($app['hash'], $config['model']))
                ->withQuery(fn (Builder $query) => $query->whereNull('disabled_at'));
        });

        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(Service::class, ServicePolicy::class);
        Gate::policy(ServiceCategory::class, ServicePolicy::class);
        Gate::policy(StoredFile::class, StoredFilePolicy::class);
        foreach ([Login::class => 'auth.login', Failed::class => 'auth.failed', Logout::class => 'auth.logout'] as $event => $action) {
            Event::listen($event, function ($event) use ($action) {
                app(ActivityRecorder::class)->authentication($event->user instanceof User ? $event->user : null, $action, $event->guard);
            });
        }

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

        // Livewire signs this memo with the component. Check it before any property update or action.
        \Livewire\on('dehydrate', function ($component, $context) {
            $tenant = app(TenantContext::class);
            if ($tenant->isOwner()) {
                $context->addMemo('actingMode', $tenant->modeStamp());
            }
        });
        \Livewire\before('hydrate', function ($component, $memo) {
            $tenant = app(TenantContext::class);
            if ($tenant->isOwner()) {
                abort_unless(($memo['actingMode'] ?? null) === $tenant->modeStamp(), 409);
            } elseif (isset($memo['actingMode'])) {
                abort(403);
            }
        });
        Event::listen(Logout::class, function (Logout $event) {
            if ($event->guard === 'web' && $event->user) {
                session()->forget('acting.'.$event->user->getAuthIdentifier());
            }
        });
    }
}
