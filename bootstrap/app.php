<?php

use App\Http\Middleware\ResetTenantContext;
use App\Http\Middleware\ResolveTenantContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn (Request $request) => route('filament.app.auth.login'));
        $middleware->prepend(ResetTenantContext::class);
        $middleware->alias(['tenant.context' => ResolveTenantContext::class]);
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenantContext::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            $status = $response->getStatusCode();

            if (in_array($status, [403, 404], true) && $request->isMethod('GET') && $request->is('app/*')
                && $request->hasSession() && $request->session()->get('acting_destination') === $request->getPathInfo()) {
                return redirect('/app/'.$request->segment(2));
            }

            if ($request->hasHeader('X-Livewire') && $status >= 400) {
                $response->setContent(json_encode(['message' => 'Não foi possível concluir a operação.'], JSON_THROW_ON_ERROR));
                $response->headers->set('Content-Type', 'application/json');
                $response->headers->remove('Content-Length');

                return $response;
            }

            if ($status >= 400 && $request->is('portal/*')) {
                $response->setContent(view('portal.error', ['status' => $status, 'tenantSlug' => $request->route('tenant')])->render());
                $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
                $response->headers->set('Cache-Control', 'no-store, private');
                $response->headers->remove('Content-Length');

                return $response;
            }

            if ($status >= 500 && $request->is('app', 'app/*', 'admin', 'admin/*', 'administrator-access*')) {
                $response->setContent(view('errors.operation')->render());
                $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
                $response->headers->remove('Content-Length');

                return $response;
            }

            return $response;
        });
    })->create();
