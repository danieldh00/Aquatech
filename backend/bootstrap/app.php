<?php

use App\Domains\Auth\RequireConfirmedTwoFactor;
use App\Domains\Auth\RequirePasswordChange;
use App\Domains\Logboek\AddDebugDetails;
use App\Domains\Logboek\AppLog;
use App\Domains\Logboek\LogRequests;
use App\Domains\Settings\Http\EnforceModuleRoutes;
use App\Domains\Settings\Http\EnsureModuleOn;
use App\Domains\Team\Http\HideSensitiveFields;
use App\Domains\Team\Http\RejectCustomerAccount;
use App\Domains\Team\Http\RejectDisabledUser;
use App\Domains\Team\Http\RequireRight;
use App\Domains\Webshop\Storefront\Routes\CloseShopPages;
use App\Domains\Website\Http\RemoveTrailingSlash;
use App\Domains\Website\Http\ScriptPolicy;
use App\Domains\Website\Http\WatchRenderer;
use App\Domains\Website\Pages\ImageController;
use App\Domains\Website\WebsiteAddress;
use App\Support\Http\OwnThrottle;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/*
 * The backend is a pure JSON API for the Vue SPA in ../frontend (ADR 0010).
 * There are no web routes: the SPA is served by the web container, which proxies /api and /sanctum here.
 * The one exception is the shop test page in routes/shop.php (HTML via Inertia SSR, ADR 0154).
 */
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Shop pages rendered with Inertia SSR (ADR 0154): no session or API middleware.
        then: function (): void {
            // The website, on its own addresses (ADR 0196). First, because the shop has the same paths.
            foreach (WebsiteAddress::hosts() as $host) {
                Route::domain($host)->name("website.{$host}.")->middleware([RemoveTrailingSlash::class, WatchRenderer::class, ScriptPolicy::class])->group(__DIR__.'/../routes/website.php');
            }
            // The images of the website on the address of the Hub too: its screens show them, also when the website itself is off here.
            Route::get('/storage/images/{file}', ImageController::class)->where('file', '[\w(][\w .()-]*\.(jpg|jpeg|png|webp|gif)')->name('website.image');
            Route::middleware(CloseShopPages::class)->group(__DIR__.'/../routes/shop.php');
        },
    )
    ->withCommands([__DIR__.'/../app/Domains/AiConnector/Console', __DIR__.'/../app/Domains/Articles/Console', __DIR__.'/../app/Domains/Auth/Console', __DIR__.'/../app/Domains/Backups/Console', __DIR__.'/../app/Domains/Invoices/Console', __DIR__.'/../app/Domains/Klanten/Console', __DIR__.'/../app/Domains/Mail/Console', __DIR__.'/../app/Domains/News/Console', __DIR__.'/../app/Domains/Planner/Console', __DIR__.'/../app/Domains/Purchasing/Console', __DIR__.'/../app/Domains/Quotes/Console', __DIR__.'/../app/Domains/ServiceRequests/Console', __DIR__.'/../app/Domains/Settings/Console', __DIR__.'/../app/Domains/StartData/Console', __DIR__.'/../app/Domains/Stock/Console', __DIR__.'/../app/Domains/TestData/Console', __DIR__.'/../app/Domains/Webshop/Console', __DIR__.'/../app/Domains/Website/Console', __DIR__.'/../app/Domains/WorkOrders/Console'])
    // Listeners live in their domain (app/Domains/<Onderwerp>/Listeners) and are found by event discovery.
    ->withEvents(discover: [__DIR__.'/../app/Domains/*/Listeners'])
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA authentication: session cookies for requests from the stateful (same-origin) frontend.
        $middleware->statefulApi();
        // No login page in this API: the guest redirect gives no address, so an unauthenticated request ends in the JSON 401 below.
        $middleware->redirectGuestsTo(fn (): ?string => null);
        // A disabled account is refused on every API route; a user who must change the password can only do that; 2FA is mandatory for users with the right `beheer`
        // or a right of the domains instellingen and systeem (allow-list inside the middleware).
        // EnforceModuleRoutes: addresses of a module that is off (Beheer > Modules) get 409 `module_off`, from the list in
        // Settings\ModuleRoutes. AddDebugDetails: error details for `beheer` while debugMode is on. RejectCustomerAccount: a webshop
        // customer never uses the app API (TAK-0170; the webshop and public routes stay open).
        // HideSensitiveFields: cost prices, margins, sales amounts and contact details only with the right for them (ADR 0168).
        $middleware->api(append: [AddDebugDetails::class, RejectDisabledUser::class, RejectCustomerAccount::class, RequirePasswordChange::class, RequireConfirmedTwoFactor::class, EnforceModuleRoutes::class, LogRequests::class, HideSensitiveFields::class]);
        // `right:<domain>` or `right:<key>` on a route: only users whose role has that right (ADR 0020 and 0168).
        // `module:<key>` on a route: writing requests get 409 `module_off` while that module is off (Beheer > Modules).
        // `throttle:<max>,<minutes>` without a name counts per route instead of for all routes together (Melding: TAK-0527).
        $middleware->alias(['throttle' => OwnThrottle::class, 'right' => RequireRight::class, 'module' => EnsureModuleOn::class]);
        // Fixed order after authentication and before route model binding: disabled account (401), customer account (403), mandatory 2FA
        // (403), right (403), and only then the lookup of an id (404). So a user without access never learns
        // whether an id exists. A module that is off (409) comes after the right. Each call places its middleware
        // directly before SubstituteBindings.
        foreach ([RejectDisabledUser::class, RejectCustomerAccount::class, RequirePasswordChange::class, RequireConfirmedTwoFactor::class, RequireRight::class, EnsureModuleOn::class, EnforceModuleRoutes::class] as $gate) {
            $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: $gate);
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Only a visitor of the website gets an error as a page.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => ! WebsiteAddress::is($request) || $request->expectsJson());
        // There is no login page in this API: an unauthenticated request is always a JSON 401, never a redirect to a
        // route named `login` (which does not exist and gave RouteNotFoundException in the Logboek).
        $exceptions->render(fn (AuthenticationException $error, Request $request) => response()->json(['message' => $error->getMessage()], 401));
        // A refusal the app answers on purpose (409, 422, ...) is not an error: no Logboek line, no error code.
        $exceptions->dontReportWhen(fn (Throwable $error): bool => AppLog::isExpectedRefusal($error));
        // Every reported error becomes a Logboek line with a short error code (ADR 0132); the file log keeps the trace.
        $exceptions->report(AppLog::reportError(...))->stop();
        // The shop shows the API's message to the customer: never a bare "Server Error" there, but a Dutch line (TAK-0152).
        // The cause stays in the Logboek with its error code.
        $exceptions->respond(function (Response $response, Throwable $error, Request $request): Response {
            $data = $response instanceof JsonResponse ? $response->getData(true) : null;
            if ($response->getStatusCode() >= 500 && $request->is('api/shop', 'api/shop/*') && is_array($data) && ($data['message'] ?? null) === 'Server Error') {
                return new JsonResponse(['message' => __('webshop.server_error'), 'code' => 'server_error'], $response->getStatusCode(), $response->headers->all());
            }

            return $response;
        });
    })->create();
