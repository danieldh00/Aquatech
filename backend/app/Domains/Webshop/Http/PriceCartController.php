<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\CartPrices;
use Illuminate\Http\JsonResponse;

/**
 * Prices a cart for a guest or a customer (ADR 0045). An unknown customer is 404, never silently a guest: the shop
 * would otherwise show private prices to a business customer. Every line carries the delivery rules that apply to its
 * article (ADR 0093), so the shop can offer only the delivery methods the cart allows. `quote_request` says whether a
 * business customer may ask a quote for this cart (ADR 0094). `shipping_class` is the shipping cost from the shipping
 * classes of the cart (TAK-0080): the shop shows it, the API charges it when the order is placed.
 *
 * A call that carries a shop session (header X-Shop-Session, ADR 0048, Melding: TAK-0183) prices only for the customer of
 * that session: a session that opens no account is refused (401), a session of another account answers as an unknown
 * customer (404), so a visitor's session can never read another customer's business prices by naming their id. A call
 * without session header is the server-rendered shop itself (the old storefront names the signed-in customer and never
 * sends the session for prices, `api-web-orders.js` priceCart); it stays as before, trusted through the shop client token,
 * until that storefront is removed.
 */
final class PriceCartController
{
    public function __invoke(PriceCartRequest $request, CustomerDirectory $customers, CartPrices $prices, ShopSessions $sessions, ShopCustomers $shopCustomers): JsonResponse
    {
        $buyer = Buyer::guest();
        $customerId = $request->customerId();
        if ($customerId !== null) {
            if ($request->headers->has('X-Shop-Session')) {
                $user = $sessions->userOf($request);
                if ($user === null) {
                    return new JsonResponse(['message' => __('webshop.session_required'), 'code' => 'shop_session_required'], 401);
                }
                if (($shopCustomers->ofUser($user->id)['id'] ?? null) !== $customerId) {
                    return new JsonResponse(['message' => __('webshop.customer_not_found'), 'code' => 'customer_not_found'], 404);
                }
            }
            $profile = $customers->pricingProfile($customerId);
            if ($profile === null) {
                return new JsonResponse(['message' => __('webshop.customer_not_found'), 'code' => 'customer_not_found'], 404);
            }
            $buyer = Buyer::fromProfile($profile);
        }

        return new JsonResponse(CartPrices::answer($prices->priced($request->lines(), $buyer, $request->country(), $request->postcode()), $buyer));
    }
}
