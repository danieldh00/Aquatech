<?php

use App\Domains\Auth\RequireConfirmedTwoFactor;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

/*
 * The backend is a pure JSON API for the Vue SPA in ../frontend (ADR 0010).
 * There are no web routes: the SPA is served by the web container, which proxies /api and /sanctum here.
 */
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([__DIR__.'/../app/Domains/Auth/Console', __DIR__.'/../app/Domains/Mail/Console'])
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA authentication: session cookies for requests from the stateful (same-origin) frontend.
        $middleware->statefulApi();
        // Mandatory 2FA on every API route (allow-list inside the middleware).
        $middleware->api(append: [RequireConfirmedTwoFactor::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => true);
    })->create();
