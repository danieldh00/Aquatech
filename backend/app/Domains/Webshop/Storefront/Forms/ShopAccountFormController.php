<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Klanten\VatNumber;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\Accounts\ShopProfile;
use App\Domains\Webshop\Http\Accounts\BusinessRequestController;
use App\Domains\Webshop\Http\Accounts\ForgotPasswordController;
use App\Domains\Webshop\Http\Accounts\LoginController;
use App\Domains\Webshop\Http\Accounts\RegisterController;
use App\Domains\Webshop\Http\Accounts\ResetPasswordController;
use App\Domains\Webshop\Http\Accounts\VerifyEmailController;
use App\Domains\Webshop\Storefront\Models\JsValue;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Domains\Webshop\Storefront\Routes\ShopGate;
use App\Domains\Webshop\Storefront\Routes\ShopLookupController;
use App\Domains\Webshop\Storefront\ShopPageRenderer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The forms of the shop's account pages, handled by Laravel instead of the old storefront (Melding: TAK-0184): log in,
 * register, password forgotten, new password, confirm e-mail address, a new confirmation mail and a business account
 * request. Step for step as their handlers in hub/backend/src/webshop/storefront.js (API mode): the storefront's limits,
 * the cross-site refusal, the captcha, then the shop account API as the storefront called it (ShopAccountApi), and the
 * same redirects, cookies, statuses and error pages (drawn by the Vue account page, as storefront-vue-account-model.js
 * builds them).
 */
final class ShopAccountFormController
{
    /** The storefront's body limit of these forms (express.urlencoded limit 4kb). */
    private const MAX_BODY_BYTES = 4096;

    /** The API route bucket of the account routes without a session (webshop-routes.php). */
    private const ACCOUNTS_BUCKET = ['accounts', 30, 3000];

    /** The API route bucket of the signed-in account routes. */
    private const ACCOUNT_BUCKET = ['account', 120, 12000];

    /** The storefront's limit on the forms behind a link from the mail: 20 per visitor per 15 minutes (accountLinkLimiter). */
    private const LINK_MAX = 20;

    private const LINK_WINDOW_SECONDS = 15 * 60;

    /** VIES look-ups for a business request: 10 per visitor per minute (viesPerVisitor). */
    private const VIES_MAX_PER_MINUTE = 10;

    /** A shop session as the storefront accepts it from the API (SESSION_PATTERN). */
    private const SESSION = '/^sps_[A-Za-z0-9]{20,100}$/';

    /**
     * Services that read settings are resolved per request (app()): the router keeps controller instances.
     */
    public function __construct(private readonly ShopPageRenderer $renderer) {}

    /**
     * POST /inloggen/: signs in and goes to the destination, or shows the form again with the error.
     */
    public function login(Request $request): Response
    {
        $early = self::early($request);
        if ($early !== null) {
            return $early;
        }
        $fields = ShopFormInput::rawFields($request);
        $next = self::nextOf(self::field($fields, 'volgende'));
        $login = mb_substr(self::field($fields, 'login'), 0, 200);
        $refusal = app(ShopCaptcha::class)->refusal($request, 'login');
        if ($refusal !== null) {
            return $this->loginForm($request, $refusal['message'], $refusal['status'], $login, $next);
        }
        $answer = ShopAccountApi::call($request, LoginController::class, [
            'email' => mb_substr(JsValue::trim(self::field($fields, 'login')), 0, 254),
            'password' => mb_substr(self::field($fields, 'password'), 0, 1024),
        ], self::ACCOUNTS_BUCKET);
        $session = $answer['data']['session'] ?? null;
        if ($answer['status'] !== 200 || ! is_string($session) || preg_match(self::SESSION, $session) !== 1) {
            $out = ShopAccountApi::refusal($answer, 'Inloggen is niet gelukt.');

            return $this->loginForm($request, $out['error'], $out['status'], $login, $next);
        }

        return self::signedIn($request, self::destination($next, '../account/'), $session);
    }

    /**
     * POST /registreren/: makes an account; signed in at once, or the page "Bevestig je e-mailadres", or the form again.
     */
    public function register(Request $request): Response
    {
        $early = self::early($request);
        if ($early !== null) {
            return $early;
        }
        $fields = ShopFormInput::rawFields($request);
        $next = self::nextOf(self::field($fields, 'volgende')) === 'afrekenen' ? 'afrekenen' : '';
        $refusal = app(ShopCaptcha::class)->refusal($request, 'register');
        if ($refusal !== null) {
            return $this->registerForm($request, $fields, $refusal['message'], $refusal['status'], $next);
        }
        // The honeypot is filled in: a robot. Act as if it worked.
        if (self::field($fields, 'website') !== '') {
            return ProfilePageController::relative('../', 303);
        }
        $password = self::field($fields, 'password');
        if (array_key_exists('password2', $fields) && $password !== self::field($fields, 'password2')) {
            return $this->registerForm($request, $fields, 'De wachtwoorden zijn niet gelijk.', 400, $next);
        }
        $business = in_array(self::field($fields, 'business'), ['ja', '1', 'on', 'true'], true);
        $body = [
            'name' => mb_substr(JsValue::trim(self::field($fields, array_key_exists('displayName', $fields) ? 'displayName' : 'name')), 0, 160),
            'email' => mb_substr(JsValue::trim(self::field($fields, 'email')), 0, 254),
            'password' => $password,
            'password_confirmation' => $password,
            'phone' => JsValue::trim(self::field($fields, 'phone')) !== '' ? JsValue::trim(self::field($fields, 'phone')) : null,
        ];
        if ($business) {
            foreach (['company_name' => 'companyName', 'kvk_number' => 'kvkNumber', 'vat_number' => 'vatNumber'] as $key => $name) {
                $value = JsValue::trim(self::field($fields, $name));
                $body[$key] = $value !== '' ? $value : null;
            }
        }
        $body['website'] = '';
        $body['form_ms'] = ShopFormInput::fillMs($request);
        $answer = ShopAccountApi::call($request, RegisterController::class, $body, self::ACCOUNTS_BUCKET);
        if ($answer['status'] !== 201) {
            $out = ShopAccountApi::refusal($answer, 'Registreren is niet gelukt.');

            return $this->registerForm($request, $fields, $out['error'], $out['status'], $next);
        }
        $account = is_array($answer['data']['account'] ?? null) ? $answer['data']['account'] : [];
        if (($answer['data']['pending_verification'] ?? false) === true) {
            return ProfilePageController::draw($this->renderer, $request, '../', 'Bevestig je e-mailadres', 'Bevestig je e-mailadres bij', ['kind' => 'check-mail', 'email' => is_scalar($account['email'] ?? null) ? (string) $account['email'] : '', 'home' => '../']);
        }
        $session = $answer['data']['session'] ?? null;
        $target = self::destination($next, '../account/');

        return is_string($session) && preg_match(self::SESSION, $session) === 1
            ? self::signedIn($request, $target, $session)
            : ProfilePageController::relative($target, 303);
    }

    /**
     * POST /wachtwoord-vergeten/: asks the API for a recovery mail; the page then says it was sent.
     */
    public function forgot(Request $request): Response
    {
        $early = self::early($request, true);
        if ($early !== null) {
            return $early;
        }
        $email = mb_substr(self::field(ShopFormInput::rawFields($request), 'email'), 0, 200);
        $refusal = app(ShopCaptcha::class)->refusal($request, 'forgot_password');
        if ($refusal !== null) {
            return $this->forgotForm($request, ['error' => $refusal['message'], 'email' => $email], $refusal['status']);
        }
        $answer = ShopAccountApi::call($request, ForgotPasswordController::class, [
            'email' => mb_substr(JsValue::trim($email), 0, 254),
            'website' => '',
            'form_ms' => ShopFormInput::fillMs($request),
        ], self::ACCOUNTS_BUCKET);
        if ($answer['status'] !== 200) {
            $out = ShopAccountApi::refusal($answer, 'Wachtwoord herstellen is nu niet mogelijk.');

            return $this->forgotForm($request, ['error' => $out['error'], 'email' => $email], $out['status']);
        }

        return $this->forgotForm($request, ['sent' => true], 200);
    }

    /**
     * POST /wachtwoord-herstellen/: sets a new password with the link from the recovery mail.
     */
    public function reset(Request $request): Response
    {
        $early = self::early($request, true);
        if ($early !== null) {
            return $early;
        }
        $fields = ShopFormInput::rawFields($request);
        $password = self::field($fields, 'password');
        if ($password !== self::field($fields, 'password2')) {
            return $this->resetForm($request, ['error' => 'De wachtwoorden zijn niet gelijk.', 'expired' => false, 'link' => self::linkOf($fields, ['token', 'email'])], 400);
        }
        $answer = ShopAccountApi::call($request, ResetPasswordController::class, [
            'token' => mb_substr(self::field($fields, 'token'), 0, 200),
            'email' => mb_substr(self::field($fields, 'email'), 0, 254),
            'password' => $password,
            'password_confirmation' => $password,
        ], self::ACCOUNTS_BUCKET);
        if ($answer['status'] !== 200) {
            $out = ShopAccountApi::refusal($answer, 'Deze link is ongeldig of verlopen.');
            $expired = ($answer['data']['code'] ?? null) === 'reset_invalid';

            return $this->resetForm($request, ['error' => $out['error'], 'expired' => $expired, 'link' => $expired ? null : self::linkOf($fields, ['token', 'email'])], $out['status']);
        }

        // Every session of the account ended (new password): sign in again.
        return $this->resetForm($request, ['done' => true], 200);
    }

    /**
     * POST /e-mail-bevestigen/: confirms the address with the signed link from the mail.
     */
    public function verify(Request $request): Response
    {
        $early = self::early($request, true);
        if ($early !== null) {
            return $early;
        }
        $fields = ShopFormInput::rawFields($request);
        $answer = ShopAccountApi::call($request, VerifyEmailController::class, [
            'id' => mb_substr(self::field($fields, 'id'), 0, 64),
            'exp' => mb_substr(self::field($fields, 'exp'), 0, 20),
            'sig' => mb_substr(self::field($fields, 'sig'), 0, 128),
        ], self::ACCOUNTS_BUCKET);
        if ($answer['status'] !== 200) {
            $out = ShopAccountApi::refusal($answer, 'Deze link is ongeldig, al gebruikt of verlopen.');

            return self::formPage($this->renderer, $request, 'E-mailadres bevestigen', 'E-mailadres bevestigen', ['kind' => 'verify', 'error' => $out['error'], 'done' => false, 'link' => null], $out['status']);
        }

        return self::formPage($this->renderer, $request, 'E-mailadres bevestigen', 'E-mailadres bevestigen', ['kind' => 'verify', 'error' => '', 'done' => true, 'link' => null], 200, null, 'account-link.js');
    }

    /**
     * POST /account/bevestigen/: a new confirmation mail. On the API the customer gets one by signing in again, so the
     * storefront always answered "not sent" (sendVerification is false in API mode).
     */
    public function resendVerification(Request $request): Response
    {
        $refused = ShopGate::refused($request);
        if ($refused !== null) {
            return $refused;
        }
        if (self::crossSite($request)) {
            return ShopGate::withHeaders(ShopFormPages::crossSite());
        }
        if (app(ShopProfile::class)->userOf($request) === null) {
            return ShopGate::withHeaders(ProfilePageController::relative('../../inloggen/', 303));
        }

        return ShopGate::withHeaders(ProfilePageController::relative('../?bevestiging=nee', 303));
    }

    /**
     * POST /account/zakelijk/: a signed-in private customer asks for a business account. A company name VIES knows
     * differently is proposed first (never overwritten silently), as the storefront did.
     */
    public function business(Request $request): Response
    {
        $early = self::early($request);
        if ($early !== null) {
            return $early;
        }
        $profile = app(ShopProfile::class);
        $user = $profile->userOf($request);
        if ($user === null) {
            return ProfilePageController::relative('../../inloggen/', 303);
        }
        if (! $profile->isCustomer($user)) {
            return response('Alleen klanten kunnen een zakelijk account aanvragen.', 403, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $fields = ShopFormInput::rawFields($request);
        $values = [
            'companyName' => mb_substr(self::field($fields, 'companyName'), 0, 120),
            'kvkNumber' => mb_substr(self::field($fields, 'kvkNumber'), 0, 20),
            'vatNumber' => mb_substr(self::field($fields, 'vatNumber'), 0, 40),
        ];
        $choice = self::field($fields, 'viesChoice');
        $vatNumber = VatNumber::normalize($values['vatNumber']);
        if ($choice !== 'keep' && JsValue::trim($values['companyName']) !== '' && VatNumber::isValid($vatNumber) && self::businessValid($values)) {
            // A full limit leaves out the proposal; the request then goes on with the customer's own name.
            $looked = ShopGate::limited($request, 'vies-winkel', self::VIES_MAX_PER_MINUTE) === null ? ShopLookupController::viesCheck($vatNumber) : null;
            $known = $looked !== null && $looked['status'] === 'geldig' && $looked['name'] !== '' && $looked['name'] !== '---' ? mb_substr($looked['name'], 0, 80) : '';
            if ($choice === 'vies' && $known === '') {
                return $this->accountPage($request, ['error' => 'VIES is nu niet bereikbaar, dus de voorgestelde bedrijfsnaam kan niet worden gebruikt. Probeer het later opnieuw of vraag aan met je eigen naam.', 'values' => $values], 200);
            }
            if ($known !== '' && mb_strtolower($known) !== mb_strtolower(JsValue::trim($values['companyName']))) {
                if ($choice !== 'vies') {
                    return $this->accountPage($request, ['error' => '', 'values' => $values, 'viesName' => $known], 200);
                }
                $values['companyName'] = $known;
            }
        }
        $session = ShopProfile::tokenOf($request);
        if ($session === null) {
            return $this->accountPage($request, ['error' => 'Log opnieuw in om een zakelijk account aan te vragen.', 'values' => $values], 401);
        }
        $answer = ShopAccountApi::call($request, BusinessRequestController::class, [
            'company_name' => mb_substr(JsValue::trim($values['companyName']), 0, 160),
            'kvk_number' => mb_substr((string) preg_replace('/\s/u', '', $values['kvkNumber']), 0, 20),
            'vat_number' => JsValue::trim($values['vatNumber']) !== '' ? mb_substr(JsValue::trim($values['vatNumber']), 0, 20) : null,
            'website' => '',
            'form_ms' => ShopFormInput::fillMs($request),
        ], self::ACCOUNT_BUCKET, $session);
        if ($answer['status'] !== 200 || ! is_array($answer['data']['account'] ?? null)) {
            $out = ShopAccountApi::refusal($answer, 'Een zakelijk account aanvragen is niet gelukt.');

            return $this->accountPage($request, ['error' => $out['error'], 'values' => $values], $out['status']);
        }

        return ProfilePageController::relative('../?aangevraagd=1', 303);
    }

    /**
     * What every account form checks first, in the storefront's order: the body limit, the shop on and the router-wide
     * limit, a form behind a mail link also its own limit, then the refusal of another site.
     */
    private static function early(Request $request, bool $mailLink = false): ?Response
    {
        $refused = ShopGate::refused($request);
        if ($refused !== null) {
            return $refused;
        }
        if (strlen($request->getContent()) > self::MAX_BODY_BYTES) {
            return response('Payload Too Large', 413, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        }
        if ($mailLink) {
            $limited = ShopGate::limited($request, 'accountlink', self::LINK_MAX, self::LINK_WINDOW_SECONDS);
            if ($limited !== null) {
                return $limited;
            }
        }

        return self::crossSite($request) ? ShopFormPages::crossSite() : null;
    }

    /** Whether the browser says the form comes from another site (Sec-Fetch-Site, as the storefront checks it). */
    private static function crossSite(Request $request): bool
    {
        return in_array($request->headers->get('sec-fetch-site'), ['cross-site', 'same-site'], true);
    }

    /**
     * A form field as String(value ?? '') in the storefront: a field sent twice is its values joined with commas.
     *
     * @param  array<string, string|list<string>>  $fields
     */
    private static function field(array $fields, string $name): string
    {
        $value = $fields[$name] ?? '';

        return is_array($value) ? implode(',', $value) : $value;
    }

    /**
     * Where a visitor goes after signing in or registering (field volgende): 'planner', 'afrekenen' (only when ordering
     * is on) or ''.
     */
    public static function nextOf(string $value): string
    {
        return $value === 'planner' || ($value === 'afrekenen' && app(ShopVisitor::class)->orderingOn()) ? $value : '';
    }

    /** The address (relative to a page one level deep) after signing in or registering. */
    public static function destination(string $next, string $fallback): string
    {
        if ($next === 'planner' && app(Modules::class)->isOn('webshop-planner')) {
            return '../app/beregening/';
        }

        return $next === 'afrekenen' ? '../afrekenen/' : $fallback;
    }

    /** A 303 to the destination with the shop session cookie. */
    private static function signedIn(Request $request, string $target, string $session): Response
    {
        $response = ProfilePageController::relative($target, 303);
        $response->headers->set('Set-Cookie', PlannerSignupController::sessionCookie($request, $session), false);

        return $response;
    }

    /**
     * The fields of a mail link for hidden fields (linkOf in storefront.js), each cut at 200 characters, as name/value
     * pairs (linkFieldsOf); null when all are empty.
     *
     * @param  array<string, string|list<string>>  $fields
     * @param  list<string>  $names
     * @return list<array{name: string, value: string}>|null
     */
    private static function linkOf(array $fields, array $names): ?array
    {
        $pairs = [];
        $filled = false;
        foreach ($names as $name) {
            $value = mb_substr(self::field($fields, $name), 0, 200);
            $filled = $filled || $value !== '';
            $pairs[] = ['name' => $name, 'value' => $value];
        }

        return $filled ? $pairs : null;
    }

    /**
     * sanitizeBusinessProfile(values) without an error (business-profile.js).
     *
     * @param  array{companyName: string, kvkNumber: string, vatNumber: string}  $values
     */
    private static function businessValid(array $values): bool
    {
        $name = JsValue::trim((string) preg_replace('/\s+/u', ' ', $values['companyName']));
        if ($name === '' || mb_strlen($name) > 80) {
            return false;
        }
        if (preg_match('/^\d{8}$/', (string) preg_replace('/[\s.\-]/u', '', $values['kvkNumber'])) !== 1) {
            return false;
        }
        $vat = VatNumber::normalize($values['vatNumber']);

        return $vat === '' || VatNumber::isValid($vat);
    }

    /**
     * A page with one form in the account frame (formPageModel): title "<title> – shop", description "<heading> bij shop.".
     *
     * @param  array<string, mixed>  $page
     */
    private static function formPage(ShopPageRenderer $renderer, Request $request, string $title, string $heading, array $page, int $status, ?ShopCaptcha $captcha = null, string $script = ''): Response
    {
        return ProfilePageController::draw($renderer, $request, '../', $title, $heading.' bij', ['heading' => $heading, ...$page], self::errorStatus($status), false, $captcha, $script);
    }

    /** A status a page can carry, as the storefront's sendPage does with the API's status. */
    private static function errorStatus(int $status): int
    {
        return $status >= 200 && $status < 600 ? $status : 400;
    }

    /** The login form again (loginModel). */
    private function loginForm(Request $request, string $error, int $status, string $login, string $next): Response
    {
        return self::formPage($this->renderer, $request, 'Inloggen', 'Inloggen', ['kind' => 'login', 'error' => $error, 'login' => $login, 'next' => $next], $status, app(ShopCaptcha::class));
    }

    /**
     * The register form again (registerModel) with the filled-in values, cut as the storefront cuts them.
     *
     * @param  array<string, string|list<string>>  $fields
     */
    private function registerForm(Request $request, array $fields, string $error, int $status, string $next): Response
    {
        $business = self::field($fields, 'business');

        return self::formPage($this->renderer, $request, 'Registreren', 'Account maken', [
            'kind' => 'register', 'error' => $error,
            'displayName' => mb_substr(self::field($fields, 'displayName'), 0, 80),
            'email' => mb_substr(self::field($fields, 'email'), 0, 200),
            'next' => $next,
            'business' => in_array($business, ['1', 'on', 'true'], true),
            'values' => [
                'companyName' => mb_substr(self::field($fields, 'companyName'), 0, 120),
                'kvkNumber' => mb_substr(self::field($fields, 'kvkNumber'), 0, 20),
                'vatNumber' => mb_substr(self::field($fields, 'vatNumber'), 0, 40),
            ],
            'opened' => (string) (int) floor(microtime(true) * 1000),
        ], $status, app(ShopCaptcha::class));
    }

    /**
     * The password forgotten page (forgotModel).
     *
     * @param  array{error?: string, email?: string, sent?: bool}  $state
     */
    private function forgotForm(Request $request, array $state, int $status): Response
    {
        return self::formPage($this->renderer, $request, 'Wachtwoord vergeten', 'Wachtwoord vergeten', [
            'kind' => 'forgot', 'error' => $state['error'] ?? '', 'email' => $state['email'] ?? '', 'sent' => $state['sent'] ?? false,
            'opened' => (string) (int) floor(microtime(true) * 1000),
        ], $status, app(ShopCaptcha::class));
    }

    /**
     * The new password page (resetModel): without link fields the page loads account-link.js, which reads #t=.
     *
     * @param  array{error?: string, done?: bool, expired?: bool, link?: list<array{name: string, value: string}>|null}  $state
     */
    private function resetForm(Request $request, array $state, int $status): Response
    {
        $link = $state['link'] ?? null;

        return self::formPage($this->renderer, $request, 'Nieuw wachtwoord', 'Nieuw wachtwoord kiezen', [
            'kind' => 'reset', 'error' => $state['error'] ?? '', 'done' => $state['done'] ?? false, 'expired' => $state['expired'] ?? false, 'link' => $link,
        ], $status, null, $link !== null ? '' : 'account-link.js');
    }

    /**
     * Mijn account again with the business request form (accountModel, business kind form): the page's own model with
     * the error, the filled-in values and a proposed VIES name.
     *
     * @param  array{error: string, values: array{companyName: string, kvkNumber: string, vatNumber: string}, viesName?: string}  $form
     */
    private function accountPage(Request $request, array $form, int $status): Response
    {
        $page = $request->duplicate();
        $page->setMethod('GET');
        $page->server->set('QUERY_STRING', '');
        $page->query->replace([]);
        $transform = static function (array $model) use ($form): array {
            $content = is_array($model['page'] ?? null) ? $model['page'] : [];
            $business = is_array($content['business'] ?? null) ? $content['business'] : [];
            if (($business['kind'] ?? null) === 'form') {
                $content['business'] = ['kind' => 'form', 'error' => $form['error'], 'viesName' => $form['viesName'] ?? '', 'values' => $form['values'], 'opened' => (string) (int) floor(microtime(true) * 1000)];
            }
            if (is_array($content['verification'] ?? null) && ($content['verification']['kind'] ?? null) === 'resend') {
                $content['verification']['sent'] = '';
            }
            $model['page'] = $content;

            return $model;
        };
        $native = app(NativeShopPages::class);
        $response = $native->handles($page) ? $native->account($page, 'account/', '', $transform) : null;
        $response ??= $this->renderer->render($page, 'account/', 'Shop/AccountPage', '', false, $transform, true, null, '');
        if ($response === null || $response->getStatusCode() !== 200) {
            return response('Deze pagina is even niet beschikbaar. Probeer het over een paar minuten opnieuw.', 503, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex', 'Retry-After' => '60']);
        }
        $response->setStatusCode(self::errorStatus($status));
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
