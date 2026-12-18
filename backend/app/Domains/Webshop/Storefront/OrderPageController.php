<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Forms\CheckoutPage;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The test addresses /test/afrekenen/ and /test/bestelling/<id>/ of the checkout and order pages in Vue (ADR 0154,
 * Melding: TAK-0179), and /test/planner/ of the planner sign-up page. Their forms post to the real addresses. When
 * drawing fails the visitor goes to the real page.
 */
final class OrderPageController
{
    /** The test page is one folder deeper than the real address: relative links get one extra step up. */
    private const ROOT_PREFIX = '../';

    /**
     * Renders the test page.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The page, the shop's own answer, or a redirect to the real page.
     */
    public function __invoke(Request $request): Response
    {
        $path = CmsPageController::pathOf($request, true);
        $query = ShopPageRenderer::rawQuery($request);
        if ($path === CheckoutPage::PATH) {
            return app(CheckoutPage::class)->show($request, self::ROOT_PREFIX, true) ?? redirect('/'.CheckoutPage::PATH.($query !== null ? '?'.$query : ''), 302);
        }

        $id = LiveOrderPageController::orderIdOf($path);
        if ($id !== null) {
            return app(NativeShopPages::class)->order($request, $id, self::ROOT_PREFIX) ?? redirect('/'.$path.($query !== null ? '?'.$query : ''), 302);
        }

        $page = app(NativeShopPages::class)->account($request, $path, self::ROOT_PREFIX);

        return $page ?? redirect('/'.$path.($query !== null ? '?'.$query : ''), 302);
    }
}
