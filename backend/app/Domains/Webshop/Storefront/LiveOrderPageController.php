<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Storefront\Forms\ShopCaptcha;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The real checkout and order pages of the shop (ADR 0154, Melding: TAK-0179): /afrekenen/ and /bestelling/<id>/.
 * They are drawn with Vue and SSR while the switch `shopVueCheckout` is on (the default; the switch is only an emergency
 * stop). The page itself (GET) with the switch off, an address without trailing slash (the old storefront redirects it)
 * or a failure goes to the old storefront for the same request (OldShopPage).
 *
 * The checkout POST comes here too (the other order forms are handled in PHP by Storefront/Forms, Melding: TAK-0181).
 * It is handed on unchanged to the storefront, which places the order and decides everything; a re-render after an error comes back as
 * view model and is drawn with Vue, every other answer (redirect to the order or the payment page, refusal) goes to the
 * visitor as it is. With the switch off the storefront answers its old page instead. A form is never handed over to
 * nginx a second time: that could submit it twice.
 *
 * The planner sign-up page /planner/ and its form use the same flow as an account page: their routes pass the Vue page
 * and the switch (`shopVueAccount`) as route defaults `component` and `switch`.
 */
final class LiveOrderPageController
{
    /** The Vue page of the checkout and order addresses, unless the route names another (route default `component`). */
    private const COMPONENT = 'Shop/OrderPage';

    /** The switch of the checkout and order addresses, unless the route names another (route default `switch`). */
    private const SWITCH = 'shopVueCheckout';

    public function __construct(private readonly ShopPageRenderer $renderer, private readonly ShopSwitch $switch) {}

    /**
     * Renders the page, or hands the request to the old storefront.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The page, the storefront's own answer, or the hand-over to the old page.
     */
    public function show(Request $request): Response
    {
        if (! str_ends_with((string) parse_url($request->getRequestUri(), PHP_URL_PATH), '/') || ! $this->switch->on(self::switchOf($request))) {
            return OldShopPage::handOver();
        }

        return $this->renderer->render($request, CmsPageController::pathOf($request, false), self::componentOf($request), '', false, null, true, self::captchaOf($request)) ?? OldShopPage::handOver();
    }

    /**
     * Hands a form on to the storefront and draws its re-render with Vue, or passes its answer on.
     *
     * @param  Request  $request  The visitor's form.
     * @return Response The re-rendered page, the storefront's answer, or a short error page when nothing could be drawn.
     */
    public function submit(Request $request): Response
    {
        $model = $this->switch->on(self::switchOf($request));

        return $this->renderer->render($request, CmsPageController::pathOf($request, false), self::componentOf($request), '', false, null, $model)
            ?? response($request->isMethod('POST') ? self::FAILED_PAGE : self::FAILED_VISIT, 502, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }

    /**
     * The Vue page of this route.
     *
     * @param  Request  $request  The visitor's request.
     * @return string The component, e.g. Shop/OrderPage.
     */
    public static function componentOf(Request $request): string
    {
        $component = $request->route('component');

        return is_string($component) ? $component : self::COMPONENT;
    }

    /**
     * The captcha whose site key the page's form carries: the new stack's for a page whose form Laravel handles itself
     * (route default `captcha` = own, Melding: TAK-0181), else null (the storefront's, which checks its own forms).
     *
     * @param  Request  $request  The visitor's request.
     */
    public static function captchaOf(Request $request): ?ShopCaptcha
    {
        return $request->route('captcha') === 'own' ? app(ShopCaptcha::class) : null;
    }

    /**
     * The switch of this route.
     *
     * @param  Request  $request  The visitor's request.
     * @return string The setting key, e.g. shopVueCheckout.
     */
    private static function switchOf(Request $request): string
    {
        $switch = $request->route('switch');

        return is_string($switch) ? $switch : self::SWITCH;
    }

    /** The answer to a visit (the payment redirect, the invoice PDF) that could not be handed on: nothing was sent, so no warning about ordering twice. */
    private const FAILED_VISIT = "<!doctype html>\n<html lang=\"nl\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1\"><meta name=\"robots\" content=\"noindex\"><title>Even niet bereikbaar – Aquatechshop.nl</title></head><body><h1>Even niet bereikbaar</h1><p>Deze pagina kon nu niet worden geladen. Probeer het over een paar minuten opnieuw.</p></body></html>\n";

    /** The answer when the storefront could not be reached or the page could not be drawn (never a second submit). */
    private const FAILED_PAGE = "<!doctype html>\n<html lang=\"nl\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1\"><meta name=\"robots\" content=\"noindex\"><title>Even niet bereikbaar – Aquatechshop.nl</title></head><body><h1>Even niet bereikbaar</h1><p>Je gegevens konden nu niet worden verwerkt. Ga terug en probeer het over een paar minuten opnieuw. Controleer bij een bestelling eerst je e-mail of <a href=\"/bestellingen/\">Mijn bestellingen</a>, zodat je niet twee keer bestelt.</p></body></html>\n";
}
