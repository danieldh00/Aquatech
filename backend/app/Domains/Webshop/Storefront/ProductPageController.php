<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The test address /test/product/<slug>/[<packaging>/] of the product page in Vue (ADR 0154, Melding: TAK-0151). When
 * drawing fails the visitor goes to the real page.
 */
final class ProductPageController
{
    /** The test page is one folder deeper than the real address: relative links get one extra step up. */
    private const ROOT_PREFIX = '../';

    public function __construct(private readonly NativeShopPages $native) {}

    /**
     * Renders the test page.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $slug  The product's address name.
     * @param  string|null  $pack  The packaging segment, or null for the item itself.
     * @return Response The page, the shop's own answer, or a redirect to the real page.
     */
    public function __invoke(Request $request, string $slug, ?string $pack = null): Response
    {
        $query = ShopPageRenderer::rawQuery($request);

        $page = $this->native->product($request, $slug, $pack, self::ROOT_PREFIX);

        return $page ?? redirect('/'.self::path($slug, $pack).($query !== null ? '?'.$query : ''), 302);
    }

    /**
     * The path of the real product page below the shop root.
     *
     * @param  string  $slug  The product's address name.
     * @param  string|null  $pack  The packaging segment, or null.
     * @return string The path, e.g. product/druppelslang/doos/.
     */
    private static function path(string $slug, ?string $pack): string
    {
        return 'product/'.rawurlencode($slug).'/'.($pack !== null ? rawurlencode($pack).'/' : '');
    }
}
