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
        // Without trailing slash the old storefront redirects; drawing here would break the relative links of the page.
        if (! str_ends_with((string) parse_url($request->getRequestUri(), PHP_URL_PATH), '/') || ! $this->switch->on('shopVueProduct')) {
            return OldShopPage::handOver();
        }

        // A product that does not exist (the 404 page) still comes from the old storefront.
        $page = $this->native->handles($request) ? $this->native->product($request, $slug, $pack, '') : null;

        return ($page ?? $this->renderer->render($request, $slug, $pack, '')) ?? OldShopPage::handOver();
    }
}
