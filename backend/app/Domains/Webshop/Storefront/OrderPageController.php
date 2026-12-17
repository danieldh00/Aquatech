<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Forms\CheckoutPage;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The test addresses /test/afrekenen/ and /test/bestelling/<id>/ of the checkout and order pages in Vue (ADR 0154,
 * Melding: TAK-0179), and /test/planner/ of the planner sign-up page: always drawn with SSR, whatever the switch of the
 * real pages says. Their forms post to the real
 * addresses. When drawing fails the visitor goes to the real page.
 */
final class OrderPageController
{
    /** The test page is one folder deeper than the real address: relative links get one extra step up. */
    private const ROOT_PREFIX = '../';

    public function __construct(private readonly ShopPageRenderer $renderer) {}

    /**
     * Renders the test page.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The page, the storefront's own answer, or a redirect to the real page.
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
            return LiveOrderPageController::orderPage($this->renderer, $request, $id, self::ROOT_PREFIX, true) ?? redirect('/'.$path.($query !== null ? '?'.$query : ''), 302);
        }

        $native = app(NativeShopPages::class);
        $page = $native->handles($request) ? $native->account($request, $path, self::ROOT_PREFIX) : null;

        return $page ?? $this->renderer->render($request, $path, LiveOrderPageController::componentOf($request), self::ROOT_PREFIX, true, null, true, LiveOrderPageController::captchaOf($request))
            ?? redirect('/'.$path.($query !== null ? '?'.$query : ''), 302);
    }
}
