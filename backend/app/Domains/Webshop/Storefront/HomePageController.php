<?php

namespace App\Domains\Webshop\Storefront;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The test address of the shop home page in Vue (ADR 0154, Melding: TAK-0163): /test/. Always drawn with SSR, whatever
 * the switch of the real page says. When drawing fails the visitor goes to the old page.
 */
final class HomePageController
{
    /** The test page is one folder deeper than the real address: relative links get one extra step up. */
    private const ROOT_PREFIX = '../';

    public function __construct(private readonly ShopPageRenderer $renderer) {}

    /**
     * Renders the test page.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The page, the storefront's own answer, or a redirect to the old page.
     */
    public function __invoke(Request $request): Response
    {
        $query = ShopPageRenderer::rawQuery($request);

        return $this->renderer->render($request, '', 'Shop/HomePage', self::ROOT_PREFIX, true)
            ?? redirect('/'.($query !== null ? '?'.$query : ''), 302);
    }
}
