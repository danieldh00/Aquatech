<?php

namespace App\Domains\Webshop\Storefront;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The real shop home page / (ADR 0154, Melding: TAK-0163). With the switch `shopVueHome` on (Beheer > Instellingen) the
 * page is drawn with Vue and SSR; with the switch off or on a failure nginx serves the old storefront page for the same
 * request (OldShopPage).
 */
final class LiveHomePageController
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
        if (! $this->switch->on('shopVueHome')) {
            return OldShopPage::handOver();
        }

        return $this->renderer->render($request, '', 'Shop/HomePage', '') ?? OldShopPage::handOver();
    }
}
