<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The test address /test/product/<slug>/[<packaging>/] of the product page in Vue (ADR 0154, Melding: TAK-0151):
 * always drawn with SSR, whatever the switch of the real page says. When drawing fails the visitor goes to the old page.
 */
final class ProductPageController
{
    /** The test page is one folder deeper than the real address: relative links get one extra step up. */
    private const ROOT_PREFIX = '../';

    public function __construct(private readonly ProductPageRenderer $renderer, private readonly NativeShopPages $native) {}

    /**
     * Renders the test page.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $slug  The product's address name.
     * @param  string|null  $pack  The packaging segment, or null for the item itself.
     * @return Response The page, the storefront's own answer, or a redirect to the old page.
     */
    public function __invoke(Request $request, string $slug, ?string $pack = null): Response
    {
        $query = ShopPageRenderer::rawQuery($request);

        // A product that does not exist (the 404 page) still comes from the old storefront.
        $page = $this->native->handles($request) ? $this->native->product($request, $slug, $pack, self::ROOT_PREFIX) : null;

        return ($page ?? $this->renderer->render($request, $slug, $pack, self::ROOT_PREFIX))
            ?? redirect('/'.ProductPageRenderer::path($slug, $pack).($query !== null ? '?'.$query : ''), 302);
    }
}
