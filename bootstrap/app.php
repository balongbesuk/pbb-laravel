<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // HTTPS is terminated by the local reverse proxy / Cloudflare Tunnel;
        // trust its X-Forwarded-* headers so generated URLs stay https.
        $middleware->trustProxies(at: '127.0.0.1');
        $middleware->web(append: [\App\Http\Middleware\HandleInertiaRequests::class,\App\Http\Middleware\SecurityHeaders::class]);
        $middleware->api(append: [\App\Http\Middleware\SecurityHeaders::class]);
        $middleware->alias(['role'=>\App\Http\Middleware\EnsureRole::class,'password.changed'=>\App\Http\Middleware\EnsurePasswordChanged::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
