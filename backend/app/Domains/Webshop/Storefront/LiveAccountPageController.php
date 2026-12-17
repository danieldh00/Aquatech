<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The real account pages of the shop (ADR 0154, Melding: TAK-0168): log in, register, forgotten and new password,
 * confirm e-mail address, Mijn account with its project lists and quotes, and Mijn bestellingen. With the switch
 * `shopVueAccount` on (Beheer > Instellingen) the page is drawn with Vue and SSR; with the switch off, an address
 * without trailing slash (the old storefront redirects it) or a failure, nginx serves the old storefront page for the
 * same request (OldShopPage). The forms themselves (POST) never reach Laravel: nginx sends them to the old storefront.
 */
final class LiveAccountPageController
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
        // Without trailing slash: the address with slash, as the old storefront redirected it (Melding: TAK-0183).
        if (! str_ends_with((string) parse_url($request->getRequestUri(), PHP_URL_PATH), '/')) {
            return ShopFallback::answer($request);
        }
        // Only the emergency switches still send a page back to the old storefront.
        if (! $this->switch->on('shopVueAccount')) {
            return OldShopPage::handOver();
        }
        $path = CmsPageController::pathOf($request, false);
        if (! $this->native->handles($request)) {
            return $this->renderer->render($request, $path, 'Shop/AccountPage', '') ?? OldShopPage::handOver();
        }

        // The page is built and drawn here (Melding: TAK-0183): a page that does not exist gets the shop's 404 page,
        // and a page the SSR server could not draw a short 503, never the old storefront.
        return $this->native->account($request, $path, '') ?? ShopFallback::unavailable();
    }
}
