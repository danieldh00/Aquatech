<?php

namespace App\Domains\Webshop\Storefront;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The real search page /zoeken/ (ADR 0154, Melding: TAK-0158). With the switch `shopVueSearch` on (Beheer >
 * Instellingen) the page is drawn with Vue and SSR; with the switch off, an address without trailing slash (the old
 * storefront redirects it) or a failure, nginx serves the old storefront page for the same request (OldShopPage).
 */
final class LiveSearchPageController
{
    public function __construct(private readonly ShopPageRenderer $renderer, private readonly ShopSwitch $switch) {}

    /**
     * Renders the page, or hands the request to the old storefront.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The page, the storefront's own answer, or the hand-over to the old page.
     */
    public function __invoke(Request $request): Response
    {
        if (! str_ends_with((string) parse_url($request->getRequestUri(), PHP_URL_PATH), '/') || ! $this->switch->on('shopVueSearch')) {
            return OldShopPage::handOver();
        }

        return $this->renderer->render($request, SearchPageController::PATH, 'Shop/SearchPage', '') ?? OldShopPage::handOver();
    }
}
