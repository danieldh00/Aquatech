<?php

namespace App\Domains\Webshop\Storefront\Routes;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The pages of the shop while the module Webshop is off (Beheer > Modules), as on a Hub that runs before the new shop
 * is open (Melding: TAK-0625, ADR 0192): the front door goes to the app, a shop page answers 404 "Niet gevonden.".
 * The pages of a customer (account, an existing order, the planner link, unsubscribing) stay open.
 */
final class CloseShopPages
{
    /** The first part of the addresses that show or sell something. */
    private const array SHOP_PAGES = ['product', 'groep', 'categorie', 'zoeken', 'over-ons', 'pagina', 'kennisbank', 'advies', 'beregening', 'contact', 'groothandel', 'winkelwagen', 'afrekenen', 'test'];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $first = $request->segment(1);
        if ($first !== null && ! in_array($first, self::SHOP_PAGES, true)) {
            return $next($request);
        }
        $off = ShopGate::shopOff();
        if ($off === null) {
            return $next($request);
        }

        return $first === null ? ShopGate::withHeaders(response('', 302, ['Location' => '/app/'])) : $off;
    }
}
