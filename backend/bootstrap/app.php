<?php

use App\Domains\Auth\RequireConfirmedTwoFactor;
use App\Domains\Auth\RequirePasswordChange;
use App\Domains\Logboek\AddDebugDetails;
use App\Domains\Logboek\AppLog;
use App\Domains\Logboek\LogRequests;
use App\Domains\Settings\Http\EnforceModuleRoutes;
use App\Domains\Settings\Http\EnsureModuleOn;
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
    ->withCommands([__DIR__.'/../app/Domains/AiConnector/Console', __DIR__.'/../app/Domains/Articles/Console', __DIR__.'/../app/Domains/Auth/Console', __DIR__.'/../app/Domains/Invoices/Console', __DIR__.'/../app/Domains/Klanten/Console', __DIR__.'/../app/Domains/Mail/Console', __DIR__.'/../app/Domains/News/Console', __DIR__.'/../app/Domains/Planner/Console', __DIR__.'/../app/Domains/Purchasing/Console', __DIR__.'/../app/Domains/Quotes/Console', __DIR__.'/../app/Domains/ServiceRequests/Console', __DIR__.'/../app/Domains/Settings/Console', __DIR__.'/../app/Domains/Stock/Console', __DIR__.'/../app/Domains/Webshop/Console', __DIR__.'/../app/Domains/WorkOrders/Console'])
    // Listeners live in their domain (app/Domains/<Onderwerp>/Listeners) and are found by event discovery.
    ->withEvents(discover: [__DIR__.'/../app/Domains/*/Listeners'])
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA authentication: session cookies for requests from the stateful (same-origin) frontend.
        $middleware->statefulApi();
        // A disabled account is refused on every API route; a user who must change the password can only do that; 2FA is mandatory for users with the right `beheer`
        // (allow-list inside the middleware).
        // EnforceModuleRoutes: addresses of a module that is off (Beheer > Modules) get 409 `module_off`, from the list in
        // Settings\ModuleRoutes. AddDebugDetails: error details for `beheer` while debugMode is on.
        $middleware->api(append: [AddDebugDetails::class, RejectDisabledUser::class, RequirePasswordChange::class, RequireConfirmedTwoFactor::class, EnforceModuleRoutes::class, LogRequests::class]);
        // `right:<key>` on a route: only users whose role has that right (ADR 0020).
        // `module:<key>` on a route: writing requests get 409 `module_off` while that module is off (Beheer > Modules).
        $middleware->alias(['right' => RequireRight::class, 'module' => EnsureModuleOn::class]);
        // Fixed order after authentication and before route model binding: disabled account (401), mandatory 2FA
        // (403), right (403), and only then the lookup of an id (404). So a user without access never learns
        // whether an id exists. A module that is off (409) comes after the right. Each call places its middleware
        // directly before SubstituteBindings.
        foreach ([RejectDisabledUser::class, RequirePasswordChange::class, RequireConfirmedTwoFactor::class, RequireRight::class, EnsureModuleOn::class, EnforceModuleRoutes::class] as $gate) {
            $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: $gate);
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => true);
        // Every reported error becomes a Logboek line with a short error code (ADR 0132); the file log keeps the trace.
        $exceptions->report(AppLog::reportError(...))->stop();
    })->create();
