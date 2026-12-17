<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Settings\Modules;
use App\Domains\Webshop\Accounts\ShopRegistration;
use App\Domains\Webshop\Http\Accounts\RegisterRequest;
use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Domains\Webshop\Storefront\ShopPageRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The sign-up form of the planner link (POST /planner/), handled by Laravel instead of the old storefront (Melding:
 * TAK-0181), step for step as its handler in hub/backend/src/webshop/storefront.js: refuse another site, the module
 * "Planner in de webshop", the captcha (action planner_signup), the honeypot, then registering as the API did (validation,
 * limit per visitor, SpamGuard, confirmation mail). Without a confirmation the account is signed in (session cookie) and
 * goes to the planner; with one the page "Bevestig je e-mailadres" follows; an error shows the form again with its status.
 */
final class PlannerSignupController
{
    /** The shop session cookie of the storefront (api-shop-accounts.js), kept 90 days by the browser. */
    private const SESSION_MAX_AGE = 90 * 24 * 60 * 60;

    /**
     * The captcha and the registration are resolved per request (app()): the router keeps controller instances, so
     * services that read settings must not be kept in the constructor.
     */
    public function __construct(private readonly ShopPageRenderer $renderer, private readonly ShopFormPages $pages) {}

    /**
     * Handles the sign-up.
     *
     * @param  Request  $request  The visitor's form (displayName, email, password, website, opened, captchaToken).
     * @return Response A redirect into the planner, the confirmation page, or the form again with the error.
     */
    public function __invoke(Request $request): Response
    {
        if (ProfilePageController::crossSite($request)) {
            return ShopFormPages::crossSite();
        }
        if (! app(Modules::class)->isOn('webshop-planner')) {
            return $this->pages->notFound($request, '../');
        }
        $refusal = app(ShopCaptcha::class)->refusal($request, 'planner_signup');
        if ($refusal !== null) {
            return $this->form($request, $refusal['message'], $refusal['status']);
        }
        if (ShopFormInput::text($request, 'website') !== '') {
            return ProfilePageController::relative('../', 303);
        }
        $password = ShopFormInput::text($request, 'password');
        $fields = [
            'name' => mb_substr(trim(ShopFormInput::text($request, 'displayName')), 0, 160),
            'email' => mb_substr(trim(ShopFormInput::text($request, 'email')), 0, 254),
            'password' => $password,
            'password_confirmation' => $password,
            'phone' => null,
        ];
        $rules = new RegisterRequest;
        $validator = Validator::make($fields, $rules->rules(), $rules->messages(), $rules->attributes());
        if ($validator->fails()) {
            return $this->form($request, (new ValidationException($validator))->getMessage(), 422);
        }
        $input = ['name' => $fields['name'], 'email' => mb_strtolower($fields['email']), 'password' => $password, 'phone' => null, 'company_name' => null, 'kvk_number' => null, 'vat_number' => null];
        $outcome = app(ShopRegistration::class)->register($input, ShopFormInput::visitor($request), ShopFormInput::spamInput($request));
        if (! isset($outcome['user'])) {
            return $this->form($request, $outcome['message'] ?? 'Registreren is niet gelukt.', $outcome['status']);
        }
        if ($outcome['pending'] ?? false) {
            return ProfilePageController::draw($this->renderer, $request, '../', 'Bevestig je e-mailadres', 'Bevestig je e-mailadres bij', ['kind' => 'check-mail', 'email' => (string) $outcome['user']->email, 'home' => '../']);
        }
        $response = ProfilePageController::relative('../app/beregening/', 303);
        $session = $outcome['session'] ?? null;
        if (is_string($session) && $session !== '') {
            $response->headers->set('Set-Cookie', self::sessionCookie($request, $session), false);
        }

        return $response;
    }

    /**
     * The shop session cookie as the storefront sets it (setSessionCookie in api-shop-accounts.js).
     *
     * @param  Request  $request  The visitor's request (https decides the __Host- name and Secure).
     * @param  string  $session  The session from ShopSessions.
     */
    public static function sessionCookie(Request $request, string $session): string
    {
        $secure = ShopVisitor::secure($request);
        $parts = [($secure ? '__Host-' : '').'aquatech_shopsessie='.$session, 'Path=/', 'Max-Age='.self::SESSION_MAX_AGE, 'HttpOnly', 'SameSite=Lax'];
        if ($secure) {
            $parts[] = 'Secure';
        }

        return implode('; ', $parts);
    }

    /**
     * The sign-up form again with the error and the filled-in name and address.
     */
    private function form(Request $request, string $error, int $status): Response
    {
        $content = [
            'kind' => 'planner',
            'heading' => 'Naar de planner',
            'error' => $error,
            'displayName' => ShopFormInput::text($request, 'displayName', 80),
            'email' => ShopFormInput::text($request, 'email', 200),
            'opened' => (string) (int) floor(microtime(true) * 1000),
        ];

        return ProfilePageController::draw($this->renderer, $request, '../', 'Planner', 'Naar de planner bij', $content, $status >= 400 && $status < 600 ? $status : 400, false, app(ShopCaptcha::class));
    }
}
