<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Webshop\Accounts\AccountLinks;
use App\Domains\Webshop\Accounts\GuestAccounts;
use App\Domains\Webshop\Http\Accounts\GuestAccountRequest;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Storefront\LiveOrderPageController;
use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Domains\Webshop\Storefront\ShopPageRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A guest makes an account after a paid order (POST /bestelling/{id}/account), handled by Laravel instead of the old
 * storefront (Melding: TAK-0181). Same steps, texts, statuses and redirects as the storefront with the webshop API
 * (storefront.js + api-shop-accounts.js registerForOrder): only a paid guest order of this browser while nobody is
 * signed in; captcha `register`; a filled honeypot looks like success; the order page again with the message on a
 * refusal. With e-mail confirmation on there is no session yet: the order page is shown once more with the notice
 * "account made" (the guest token stops working); otherwise the session cookie is set and the page reloads.
 */
final class GuestAccountFormController
{
    /**
     * The services are resolved per request (app()): the router keeps controller instances, so services that read
     * settings must not be kept in the constructor.
     */
    public function __construct(private readonly ShopPageRenderer $renderer, private readonly ShopFormPages $pages) {}

    /**
     * Handles the form.
     *
     * @param  Request  $request  The visitor's form (password, password2, website, captchaToken).
     * @param  string  $id  The order id from the address.
     * @return Response A redirect, the order page with the notice or the refusal, or a refusal as text.
     */
    public function __invoke(Request $request, string $id): Response
    {
        $visitor = app(ShopVisitor::class);
        if (ProfilePageController::crossSite($request)) {
            return ShopFormPages::crossSite();
        }
        if (! $visitor->orderingOn()) {
            return self::noStore($this->pages->notFound($request, '../'));
        }
        $access = $visitor->orderAccess($request, $id);
        if ($access === null) {
            return self::noStore($this->pages->noOrderAccess($request, '../../'));
        }
        $order = $access['order'];
        if (! $access['guest'] || $access['user'] !== null || $order->customer_id !== null || $order->pay_status !== WebOrder::PAY_PAID) {
            return ProfilePageController::relative('./', 303);
        }
        $refusal = app(ShopCaptcha::class)->refusal($request, 'register');
        if ($refusal !== null) {
            return $this->orderPage($request, $id, ['accountOffer' => $refusal['message']], $refusal['status']);
        }
        if (ShopFormInput::text($request, 'website') !== '') {
            return ProfilePageController::relative('../../', 303);
        }
        $password = ShopFormInput::text($request, 'password');
        if ($password !== ShopFormInput::text($request, 'password2')) {
            return $this->orderPage($request, $id, ['accountOffer' => 'De wachtwoorden zijn niet gelijk.'], 400);
        }
        $rules = new GuestAccountRequest;
        $validator = Validator::make(['password' => $password, 'password_confirmation' => $password], $rules->rules(), [], $rules->attributes());
        if ($validator->fails()) {
            return $this->orderPage($request, $id, ['accountOffer' => (new ValidationException($validator))->getMessage()], 422);
        }
        // With e-mail confirmation the order page after linking is drawn from what the guest saw before: once the order
        // belongs to the account, the guest token no longer opens it.
        $before = app(AccountLinks::class)->verificationRequired() ? $this->draw($this->model($request, $id), ['accountCreated' => true], 200) : null;
        $made = app(GuestAccounts::class)->create($order, $password, ShopFormInput::visitor($request));
        if (! isset($made['user'])) {
            return $this->orderPage($request, $id, ['accountOffer' => $made['message'] ?? 'Een account maken is niet gelukt.'], $made['status']);
        }
        if ($made['pending'] ?? false) {
            return $before ?? self::unavailable();
        }
        $response = ProfilePageController::relative('./?account=1', 303);
        $session = $made['session'] ?? null;
        if (is_string($session) && $session !== '') {
            $response->headers->set('Set-Cookie', PlannerSignupController::sessionCookie($request, $session), false);
        }

        return $response;
    }

    /**
     * The order page again with a change, as the storefront draws it now.
     *
     * @param  array{accountOffer?: string, accountCreated?: bool}  $change
     */
    private function orderPage(Request $request, string $id, array $change, int $status): Response
    {
        return $this->draw($this->model($request, $id), $change, $status >= 400 && $status < 600 ? $status : 400);
    }

    /**
     * What the order page is drawn from: the visit read with GET (the form never goes to the storefront) and the order.
     *
     * @return array{request: Request, id: string}
     */
    private function model(Request $request, string $id): array
    {
        $page = $request->duplicate();
        $page->setMethod('GET');
        $page->request->replace([]);

        return ['request' => $page, 'id' => $id];
    }

    /**
     * Draws the order page with the change: the refusal in the block "Account maken", or after linking with e-mail
     * confirmation the notice (the page is then no guest page any more, without invoice and returns, as the storefront
     * draws it with the order of the new account).
     *
     * @param  array{request: Request, id: string}  $source
     * @param  array{accountOffer?: string, accountCreated?: bool}  $change
     */
    private function draw(array $source, array $change, int $status): Response
    {
        $transform = static function (array $model) use ($change): array {
            $page = is_array($model['page'] ?? null) ? $model['page'] : [];
            if (isset($change['accountOffer'])) {
                $offer = is_array($page['accountOffer'] ?? null) ? $page['accountOffer'] : ['email' => ''];
                $offer['error'] = $change['accountOffer'];
                $page['accountOffer'] = $offer;
            }
            if ($change['accountCreated'] ?? false) {
                $page = [...$page, 'guest' => false, 'accountCreated' => true, 'accountOffer' => null, 'invoice' => '', 'returns' => null, 'edit' => null];
                if (is_string($page['thanksText'] ?? null)) {
                    $page['thanksText'] = str_replace(' met de link naar deze bestelling', '', $page['thanksText']);
                }
            }
            $model['page'] = $page;

            return $model;
        };
        $response = LiveOrderPageController::orderPage($this->renderer, $source['request'], $source['id'], '', false, $transform);
        if ($response === null || $response->getStatusCode() !== 200) {
            return self::unavailable();
        }
        $response->setStatusCode($status);

        return self::noStore($response);
    }

    /** The answer when the order page could not be drawn. */
    private static function unavailable(): Response
    {
        return response('Deze pagina is even niet beschikbaar. Probeer het over een paar minuten opnieuw.', 503, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex', 'Retry-After' => '60']);
    }

    /** The answer, never kept by a cache. */
    private static function noStore(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
