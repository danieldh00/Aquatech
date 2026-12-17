<?php

namespace App\Domains\Team\Http;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A webshop customer (role of the kind `klant`) never uses the app (TAK-0170): every API route of the back office, the
 * portal and the planner answers 403 `customer_account`, also with a session that was opened before this rule. The SPA
 * then sends the visitor to the webshop account page (`shop` in the answer). Runs on the whole `api` group, so every new
 * route is closed for customers by default.
 *
 * Open: the webshop API (`api/shop/*`, which authenticates the shop itself and takes the customer from X-Shop-Session),
 * the public links (`api/public/*`, token in the request) and the status/theme routes the login screen needs. Fortify's
 * /api/auth/* routes are in the `web` group; the sign-in itself refuses customers in FortifyServiceProvider.
 */
final class RejectCustomerAccount
{
    /** Paths that never look at the signed-in app user, or that the login screen needs. */
    private const array OPEN_PATHS = ['api/shop', 'api/shop/*', 'api/public/*'];

    /** Route names the login screen calls before it knows who is signed in. */
    private const array OPEN_ROUTES = ['status', 'settings.theme-css'];

    /** Where the SPA sends a customer: the account page of the webshop (relative to the site root). */
    public const string SHOP_ACCOUNT_PATH = '/account/';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isCustomer() && ! $request->is(...self::OPEN_PATHS) && ! $request->routeIs(...self::OPEN_ROUTES)) {
            return new JsonResponse([
                'message' => __('auth.customer_account'),
                'code' => 'customer_account',
                'shop' => self::SHOP_ACCOUNT_PATH,
            ], 403);
        }

        return $next($request);
    }
}
