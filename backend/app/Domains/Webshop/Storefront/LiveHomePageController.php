<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The real shop home page / (ADR 0154, Melding: TAK-0163). With the switch `shopVueHome` on (Beheer > Instellingen) the
 * page is drawn with Vue and SSR; with the switch off or on a failure nginx serves the old storefront page for the same
 * request (OldShopPage).
 */
final class LiveHomePageController
{
    public function __construct(private readonly ShopPageRenderer $renderer, private readonly ShopSwitch $switch, private readonly NativeShopPages $native) {}

    /**
     * Renders the page, or hands the request to the old storefront.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The page, the storefront's own answer, or the hand-over to the old page.
     */
    public function __invoke(Request $request): Response
    {
        // Only the emergency switches still send a page back to the old storefront.
        if (! $this->switch->on('shopVueHome')) {
            return OldShopPage::handOver();
        }
        if (! $this->native->handles($request)) {
            return $this->renderer->render($request, '', 'Shop/HomePage', '') ?? OldShopPage::handOver();
        }

        // The page is built and drawn here (Melding: TAK-0183): a page that does not exist gets the shop's 404 page,
        // and a page the SSR server could not draw a short 503, never the old storefront.
        return $this->native->home($request, '') ?? ShopFallback::unavailable();
    }
}
