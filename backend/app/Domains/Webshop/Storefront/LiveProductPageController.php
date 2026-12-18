<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The real product page /product/<slug>/[<packaging>/] (ADR 0154, Melding: TAK-0154). With the switch
 * `shopVueProduct` on (Beheer > Instellingen) the page is drawn with Vue and SSR; with the switch off, or when
 * drawing fails, nginx serves the old storefront page for the same request (OldShopPage).
 */
final class LiveProductPageController
{
    public function __construct(private readonly ProductPageRenderer $renderer, private readonly NativeShopPages $native, private readonly ShopSwitch $switch) {}

    /**
     * Renders the product page, or hands the request to the old storefront.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $slug  The product's address name.
     * @param  string|null  $pack  The packaging segment, or null for the item itself.
     * @return Response The page, the storefront's own answer, or the hand-over to the old page.
     */
    public function __invoke(Request $request, string $slug, ?string $pack = null): Response
    {
        // Without trailing slash: the address with slash, as the old storefront redirected it (Melding: TAK-0183).
        if (! str_ends_with((string) parse_url($request->getRequestUri(), PHP_URL_PATH), '/')) {
            return ShopFallback::answer($request);
        }
        // Only the emergency switches still send a page back to the old storefront.
        if (! $this->switch->on('shopVueProduct')) {
            return OldShopPage::handOver();
        }
        if (! $this->native->handles($request)) {
            return $this->renderer->render($request, $slug, $pack, '') ?? OldShopPage::handOver();
        }

        // The page is built and drawn here (Melding: TAK-0183): a page that does not exist gets the shop's 404 page,
        // and a page the SSR server could not draw a short 503, never the old storefront.
        return $this->native->product($request, $slug, $pack, '') ?? ShopFallback::unavailable();
    }
}
