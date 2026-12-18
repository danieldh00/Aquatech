<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The test addresses /test/groep/<slug>/ and /test/categorie/<slug>/ of the main category and category pages in Vue
 * (ADR 0154, Melding: TAK-0155). When drawing fails the visitor goes to the real page.
 */
final class BrowsePageController
{
    /** The test page is one folder deeper than the real address: relative links get one extra step up. */
    private const ROOT_PREFIX = '../';

    public function __construct(private readonly NativeShopPages $native) {}

    /**
     * Renders the test page.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $slug  The category's address name.
     * @param  string  $kind  `groep` (main category) or `categorie` (category), a route default (comes after the URI parameters).
     * @return Response The page, the shop's own answer, or a redirect to the real page.
     */
    public function __invoke(Request $request, string $slug, string $kind): Response
    {
        $path = self::path($kind, $slug);
        $query = ShopPageRenderer::rawQuery($request);

        $page = $this->native->browse($request, $kind, $slug, self::ROOT_PREFIX);

        return $page ?? redirect('/'.$path.($query !== null ? '?'.$query : ''), 302);
    }

    /**
     * The path of the real page below the shop root.
     *
     * @param  string  $kind  `groep` or `categorie`.
     * @param  string  $slug  The category's address name.
     * @return string The path, e.g. categorie/druppelslangen/.
     */
    public static function path(string $kind, string $slug): string
    {
        return $kind.'/'.rawurlencode($slug).'/';
    }
}
