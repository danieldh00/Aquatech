<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The test address /test/groothandel/ of the wholesale window in Vue (ADR 0154, Melding: TAK-0171): always drawn with SSR,
 * whatever the switch of the real page says.
 * When drawing fails the visitor goes to the old page.
 */
final class WholesalePageController
{
    /** The test page is one folder deeper than the real address: relative links get one extra step up. */
    private const ROOT_PREFIX = '../';

    /** The path of the old page below the shop root. */
    public const PATH = 'groothandel/';

    public function __construct(private readonly ShopPageRenderer $renderer, private readonly NativeShopPages $native) {}

    /**
     * Renders the test page.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The page, the storefront's own answer, or a redirect to the old page.
     */
    public function __invoke(Request $request): Response
    {
        $query = ShopPageRenderer::rawQuery($request);

        $page = $this->native->handles($request) ? $this->native->wholesale($request, self::ROOT_PREFIX) : null;

        return $page ?? $this->renderer->render($request, self::PATH, 'Shop/WholesalePage', self::ROOT_PREFIX, true)
            ?? redirect('/'.self::PATH.($query !== null ? '?'.$query : ''), 302);
    }
}
