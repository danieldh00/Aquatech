<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Forms\CheckoutPage;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The real checkout and order pages of the shop (ADR 0154, Melding: TAK-0179): /afrekenen/ and /bestelling/<id>/, and the
 * planner sign-up page /planner/ (an account page). They are drawn with Vue and SSR; an address without trailing slash is
 * redirected and a page the SSR server could not draw is a short 503 (TAK-0201: the old storefront is gone).
 *
 * The checkout page gets its money (shipping options, totals, payment methods) from PHP (Forms\CheckoutPage) and its
 * form is handled by Forms\CheckoutFormController (Melding: TAK-0181), like the other order forms in Storefront/Forms.
 */
final class LiveOrderPageController
{
    /**
     * Renders the page.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The page or the shop's own answer.
     */
    public function show(Request $request): Response
    {
        // Without trailing slash: the address with slash, as the old storefront redirected it (Melding: TAK-0183).
        if (! str_ends_with((string) parse_url($request->getRequestUri(), PHP_URL_PATH), '/')) {
            return ShopFallback::answer($request);
        }

        $path = CmsPageController::pathOf($request, false);
        if ($path === CheckoutPage::PATH) {
            return app(CheckoutPage::class)->show($request, '', false) ?? ShopFallback::unavailable();
        }

        $id = self::orderIdOf($path);
        $native = app(NativeShopPages::class);
        if ($id !== null) {
            return $native->order($request, $id, '') ?? ShopFallback::unavailable();
        }

        return $native->account($request, $path, '') ?? ShopFallback::unavailable();
    }

    /**
     * The order id of an order page path (bestelling/<id>/), or null for another page.
     */
    public static function orderIdOf(string $path): ?string
    {
        return preg_match('#^bestelling/([^/]+)/$#', $path, $match) === 1 ? rawurldecode($match[1]) : null;
    }
}
