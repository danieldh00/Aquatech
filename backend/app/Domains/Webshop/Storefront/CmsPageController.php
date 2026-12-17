<?php

namespace App\Domains\Webshop\Storefront;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The test addresses of the CMS pages in Vue (ADR 0154, Melding: TAK-0161): /test/over-ons/, /test/pagina/<slug>/,
 * /test/kennisbank/..., /test/advies/.... Always drawn with SSR, whatever the switch of the real pages says. When
 * drawing fails the visitor goes to the old page.
 */
final class CmsPageController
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
        $path = self::pathOf($request, true);
        $query = ShopPageRenderer::rawQuery($request);

        return $this->renderer->render($request, $path, 'Shop/CmsPage', self::ROOT_PREFIX, true)
            ?? redirect('/'.$path.($query !== null ? '?'.$query : ''), 302);
    }

    /**
     * The path of the old page below the shop root, as the visitor sent it (percent-encoding kept), with trailing slash.
     *
     * @param  Request  $request  The visitor's request.
     * @param  bool  $test  Whether the request is for the /test/ address (that prefix is removed).
     * @return string The path, e.g. kennisbank/tips/waterdruk/.
     */
    public static function pathOf(Request $request, bool $test): string
    {
        $path = trim((string) parse_url($request->getRequestUri(), PHP_URL_PATH), '/');
        if ($test && str_starts_with($path, 'test/')) {
            $path = substr($path, 5);
        }

        return $path.'/';
    }
}
