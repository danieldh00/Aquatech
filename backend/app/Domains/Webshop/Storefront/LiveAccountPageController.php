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
        if (! str_ends_with((string) parse_url($request->getRequestUri(), PHP_URL_PATH), '/') || ! $this->switch->on('shopVueAccount')) {
            return OldShopPage::handOver();
        }

        $path = CmsPageController::pathOf($request, false);
        // The model built here (Melding: TAK-0183); the old storefront's model only with the switch off or as fallback.
        $page = $this->native->handles($request) ? $this->native->account($request, $path, '') : null;

        return $page ?? $this->renderer->render($request, $path, 'Shop/AccountPage', '') ?? OldShopPage::handOver();
    }
}
