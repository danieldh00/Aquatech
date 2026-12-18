<?php

namespace App\Domains\Webshop\Storefront;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every shop address that no other nginx location takes (Melding: TAK-0183): nginx hands it over as /__shop-fallback
 * with the original address in the FastCGI parameter SHOP_ORIGINAL_URI (a server parameter, so a visitor cannot set
 * it). Answered as the old app answered it: redirects of old addresses, /sw.js, the address with slash, or the shop's
 * 404 page. Without the parameter (a direct visit of /__shop-fallback) the address itself is the one answered.
 */
final class ShopFallbackController
{
    /**
     * Answers the address.
     *
     * @param  Request  $request  The visitor's request.
     */
    public function __invoke(Request $request): Response
    {
        $original = $request->server('SHOP_ORIGINAL_URI');

        return ShopFallback::answer($request, is_string($original) && str_starts_with($original, '/') ? $original : null);
    }
}
