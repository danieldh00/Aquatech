<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The test address of the shop home page in Vue (ADR 0154, Melding: TAK-0163): /test/. Always drawn with SSR. When
 * drawing fails the visitor goes to the real page.
 */
final class HomePageController
{
    /** The test page is one folder deeper than the real address: relative links get one extra step up. */
    private const ROOT_PREFIX = '../';

    public function __construct(private readonly NativeShopPages $native) {}

    /**
     * Renders the test page.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The page, the shop's own answer, or a redirect to the real page.
     */
    public function __invoke(Request $request): Response
    {
        $query = ShopPageRenderer::rawQuery($request);

        $page = $this->native->home($request, self::ROOT_PREFIX);

        return $page ?? redirect('/'.($query !== null ? '?'.$query : ''), 302);
    }
}
