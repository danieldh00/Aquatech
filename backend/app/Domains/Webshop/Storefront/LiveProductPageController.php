<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The real product page /product/<slug>/[<packaging>/] (ADR 0154, Melding: TAK-0154). The page is drawn with Vue and
 * SSR (Melding: TAK-0183); an address without trailing slash is redirected, a page that does not exist gets the shop's
 * 404 page and a page the SSR server could not draw a short 503 (TAK-0201: the old storefront is gone).
 */
final class LiveProductPageController
{
    public function __construct(private readonly NativeShopPages $native) {}

    /**
     * Renders the product page, or the shop's own answer.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $slug  The product's address name.
     * @param  string|null  $pack  The packaging segment, or null for the item itself.
     * @return Response The page or the shop's own answer.
     */
    public function __invoke(Request $request, string $slug, ?string $pack = null): Response
    {
        // Without trailing slash: the address with slash, as the old storefront redirected it (Melding: TAK-0183).
        if (! str_ends_with((string) parse_url($request->getRequestUri(), PHP_URL_PATH), '/')) {
            return ShopFallback::answer($request);
        }

        // The page is built and drawn here (Melding: TAK-0183): a page that does not exist gets the shop's 404 page,
        // and a page the SSR server could not draw a short 503, never the old storefront.
        return $this->native->product($request, $slug, $pack, '') ?? ShopFallback::unavailable();
    }
}
