<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use App\Http\Middleware\ReplaceFrontendCopy;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn (): string => route('login'));
        $middleware->redirectUsersTo(fn (): string => route('home'));
        $middleware->alias([
            'permission' => PermissionMiddleware::class,
            'role' => RoleMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'frontend.copy' => ReplaceFrontendCopy::class,
            'form.guard' => \App\Http\Middleware\FormGuard::class,
            'region.scope' => \App\Http\Middleware\ScopeToRegion::class,
            'two-factor' => \App\Http\Middleware\EnsureTwoFactor::class,
            'partner.scope' => \App\Http\Middleware\ScopeToPartner::class,
        ]);
        // Partner logins are filtered before route-model binding, so another partner's record is a 404 (sprint note 40).
        $middleware->prependToPriorityList(\Illuminate\Routing\Middleware\SubstituteBindings::class, \App\Http\Middleware\ScopeToPartner::class);
        $middleware->prependToPriorityList(\Illuminate\Routing\Middleware\SubstituteBindings::class, \App\Http\Middleware\ScopeToRegion::class);
        // One-click unsubscribe from mail apps posts without a CSRF token; the link itself is signed (CASL, CRM §24).
        $middleware->validateCsrfTokens(except: ['unsubscribe/*']);
        // Where website visitors came from, for the leads they send (CRM §3).
        $middleware->appendToGroup('web', \App\Http\Middleware\RememberAttribution::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Error reporting (CRM §25): every reported error is also counted in Admin › System health (and still logged).
        $exceptions->report(fn (\Throwable $e) => \App\Support\SystemHealth::recordError($e));
        // Sprint notes 43–44: rate-limited public form posts are logged for Admin › Spam protection.
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, \Illuminate\Http\Request $request) {
            if ($request->isMethod('post') && !$request->is('admin', 'admin/*', 'login')) {
                \App\Http\Middleware\FormGuard::log($request, 'rate_limited');
            }

            return null;
        });
    })->create();
