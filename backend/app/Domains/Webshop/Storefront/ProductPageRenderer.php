<?php

namespace App\Domains\Webshop\Storefront;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Draws the shop product page (ADR 0154, Melding: TAK-0151, TAK-0154): the path of the old page and the Vue page
 * `Shop/ProductPage`, drawn by the ShopPageRenderer. Used by the test address /test/product/ (ProductPageController) and
 * by the real /product/ address while its switch is on (LiveProductPageController).
 */
final class ProductPageRenderer
{
    public function __construct(private readonly ShopPageRenderer $renderer) {}

    /**
     * Renders the product page.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $slug  The product's address name.
     * @param  string|null  $pack  The packaging segment, or null for the item itself.
     * @param  string  $rootPrefix  Extra steps up for relative links: '../' on the test address, '' on the real one.
     * @return Response|null The page or the storefront's own answer; null when the page could not be drawn.
     */
    public function render(Request $request, string $slug, ?string $pack, string $rootPrefix): ?Response
    {
        return $this->renderer->render($request, self::path($slug, $pack), 'Shop/ProductPage', $rootPrefix);
    }

    /**
     * The path of the old product page below the shop root.
     *
     * @param  string  $slug  The product's address name.
     * @param  string|null  $pack  The packaging segment, or null.
     * @return string The path, e.g. product/druppelslang/doos/.
     */
    public static function path(string $slug, ?string $pack): string
    {
        return 'product/'.rawurlencode($slug).'/'.($pack !== null ? rawurlencode($pack).'/' : '');
    }
}
