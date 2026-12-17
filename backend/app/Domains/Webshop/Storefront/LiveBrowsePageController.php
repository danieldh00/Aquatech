<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The real main category and category pages /groep/<slug>/ and /categorie/<slug>/ (ADR 0154, Melding: TAK-0155). With
 * the switch `shopVueBrowse` on (Beheer > Instellingen) the page is drawn with Vue and SSR; with the switch off, an
 * address without trailing slash (the old storefront redirects it) or a failure, nginx serves the old storefront
 * page for the same request (OldShopPage).
 */
final class LiveBrowsePageController
{
    public function __construct(private readonly ShopPageRenderer $renderer, private readonly ShopSwitch $switch, private readonly NativeShopPages $native) {}

    /**
     * Renders the page, or hands the request to the old storefront.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $slug  The category's address name.
     * @param  string  $kind  `groep` (main category) or `categorie` (category), a route default (comes after the URI parameters).
     * @return Response The page, the storefront's own answer, or the hand-over to the old page.
     */
    public function __invoke(Request $request, string $slug, string $kind): Response
    {
        if (! str_ends_with((string) parse_url($request->getRequestUri(), PHP_URL_PATH), '/') || ! $this->switch->on('shopVueBrowse')) {
            return OldShopPage::handOver();
        }

        // A category that does not exist (the 404 page) still comes from the old storefront.
        $page = $this->native->handles($request) ? $this->native->browse($request, $kind, $slug, '') : null;
        $page ??= $this->renderer->render($request, BrowsePageController::path($kind, $slug), 'Shop/BrowsePage', '');

        return $page ?? OldShopPage::handOver();
    }
}
