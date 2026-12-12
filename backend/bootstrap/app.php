<?php

use App\Domains\Auth\RequireConfirmedTwoFactor;
use App\Domains\Team\Http\RejectDisabledUser;
use App\Domains\Team\Http\RequireRight;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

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
    ->withCommands([__DIR__.'/../app/Domains/Articles/Console', __DIR__.'/../app/Domains/Auth/Console', __DIR__.'/../app/Domains/Klanten/Console', __DIR__.'/../app/Domains/Mail/Console'])
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA authentication: session cookies for requests from the stateful (same-origin) frontend.
        $middleware->statefulApi();
        // A disabled account is refused on every API route; 2FA is mandatory for users with the right `beheer`
        // (allow-list inside the middleware).
        $middleware->api(append: [RejectDisabledUser::class, RequireConfirmedTwoFactor::class]);
        // `right:<key>` on a route: only users whose role has that right (ADR 0020).
        $middleware->alias(['right' => RequireRight::class]);
        // Fixed order after authentication and before route model binding: disabled account (401), mandatory 2FA
        // (403), right (403), and only then the lookup of an id (404). So a user without access never learns
        // whether an id exists. Each call places its middleware directly before SubstituteBindings.
        foreach ([RejectDisabledUser::class, RequireConfirmedTwoFactor::class, RequireRight::class] as $gate) {
            $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: $gate);
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => true);
    })->create();
