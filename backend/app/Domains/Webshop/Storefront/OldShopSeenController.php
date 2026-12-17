<?php

namespace App\Domains\Webshop\Storefront;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The mirror target of nginx (Melding: TAK-0183): every request that still reaches the old storefront arrives here
 * once more, without body, with the FastCGI parameters SHOP_OLD_APP_HIT and SHOP_ORIGINAL_URI (server parameters, so
 * a visitor cannot set them). Counted by OldShopTraffic; nginx throws the answer away. Without the parameter the
 * address is answered like any unknown shop address.
 */
final class OldShopSeenController
{
    /**
     * Counts the request.
     *
     * @param  Request  $request  The mirrored request.
     */
    public function __invoke(Request $request, OldShopTraffic $traffic): Response
    {
        $original = $request->server('SHOP_ORIGINAL_URI');
        if ($request->server('SHOP_OLD_APP_HIT') !== '1' || ! is_string($original) || ! str_starts_with($original, '/')) {
            return ShopFallback::answer($request, null);
        }
        $traffic->record($original);

        return response()->noContent();
    }
}
