<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The real cart page /winkelwagen/ (ADR 0154, Melding: TAK-0164). With the switch `shopVueCart` on (Beheer >
 * Instellingen) the page is drawn with Vue and SSR; with the switch off, an address without trailing slash (the old
 * storefront redirects it) or a failure, nginx serves the old storefront page for the same request (OldShopPage).
 */
final class LiveCartPageController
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
        if (! str_ends_with((string) parse_url($request->getRequestUri(), PHP_URL_PATH), '/') || ! $this->switch->on('shopVueCart')) {
            return OldShopPage::handOver();
        }

        // With ordering off (the 404 page) the old storefront still answers.
        $page = $this->native->handles($request) ? $this->native->cart($request, '', false) : null;
        $page ??= $this->renderer->render($request, CartPageController::PATH, 'Shop/CartPage', '');

        return $page ?? OldShopPage::handOver();
    }
}
