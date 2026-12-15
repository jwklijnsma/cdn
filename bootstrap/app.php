<?php

use App\Http\Middleware\AccountGuard;
use App\Http\Middleware\AuthenticateEdge;
use App\Http\Middleware\RequireRole;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // X-Forwarded-* is only believed from a reverse proxy or ingress on a private address,
        // so a visitor cannot fake the address the sign-in limits and the audit log rely on.
        $middleware->trustProxies(at: env('CDN_TRUSTED_PROXIES', '10.0.0.0/8,172.16.0.0/12,192.168.0.0/16,127.0.0.0/8,::1,fc00::/7'));
        $middleware->web(append: [SecurityHeaders::class]);
        $middleware->alias([
            'role' => RequireRole::class,
            'account' => AccountGuard::class,
            'edge' => AuthenticateEdge::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
