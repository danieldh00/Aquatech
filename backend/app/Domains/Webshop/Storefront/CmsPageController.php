<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The test addresses of the CMS pages in Vue (ADR 0154, Melding: TAK-0161): /test/over-ons/, /test/pagina/<slug>/,
 * /test/kennisbank/..., /test/advies/.... Always drawn with SSR. When drawing fails the visitor goes to the real page.
 */
final class CmsPageController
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
        $path = self::pathOf($request, true);
        $query = ShopPageRenderer::rawQuery($request);

        $page = $this->native->cms($request, $path, self::ROOT_PREFIX);

        return $page ?? redirect('/'.$path.($query !== null ? '?'.$query : ''), 302);
    }

    /**
     * The path of the real page below the shop root, as the visitor sent it (percent-encoding kept), with trailing slash.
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
