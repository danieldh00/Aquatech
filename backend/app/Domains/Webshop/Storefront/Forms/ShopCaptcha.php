<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\Spam\CaptchaSettings;
use App\Domains\Settings\Spam\CaptchaVerifier;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The invisible captcha of the shop forms Laravel handles itself (Melding: TAK-0181), as the old storefront's captchaGate
 * (hub/backend/src/server.js, beveiliging/captcha.js): the form field `captchaToken`, the action of the form, the same
 * messages and statuses (400 refused, 503 provider not available), and an audit line `captcha_geweigerd` without the token.
 *
 * It follows the captcha setting of the new stack (Beheer > Toegang & beveiliging), but only while that is Google reCAPTCHA:
 * the shop pages load Google's script only (shared/captcha.js). With Turnstile chosen the shop forms run without captcha
 * until the shop learns Turnstile. The pages these forms belong to get the same site key from this class (withKey), so the
 * page and the check always follow the same setting.
 */
final class ShopCaptcha
{
    /** The extra Content-Security-Policy sources of Google reCAPTCHA (cspWith in beveiliging/captcha.js). */
    private const CSP_ADDITIONS = [
        'script-src' => ['https://www.google.com/recaptcha/', 'https://www.gstatic.com/recaptcha/'],
        'connect-src' => ['https://www.google.com/recaptcha/'],
        'frame-src' => ['https://www.google.com/recaptcha/', 'https://recaptcha.google.com/recaptcha/'],
    ];

    public function __construct(
        private readonly CaptchaSettings $settings,
        private readonly CaptchaVerifier $verifier,
        private readonly AuditLog $audit,
    ) {}

    /**
     * The site key the shop pages put in their forms: only while the captcha is active and is reCAPTCHA.
     *
     * @return string The site key, empty when the shop forms run without captcha.
     */
    public function siteKey(): string
    {
        $view = $this->settings->publicView();

        return $view !== null && $view['provider'] === CaptchaSettings::RECAPTCHA ? $view['site_key'] : '';
    }

    /**
     * Checks the captcha of a form.
     *
     * @param  Request  $request  The visitor's form.
     * @param  string  $action  The action of the form (login, register, planner_signup, checkout, ...).
     * @return array{status: int, message: string}|null Null when the form may go on, otherwise the refusal.
     */
    public function refusal(Request $request, string $action): ?array
    {
        if ($this->siteKey() === '') {
            return null;
        }
        $outcome = $this->verifier->check($action, $request->input('captchaToken'), $request->ip());
        if ($outcome['ok']) {
            return null;
        }
        $reason = $outcome['reason'];
        if ($reason !== 'missing') {
            $this->audit->record('captcha_geweigerd', null, ['action' => $action, 'reason' => $reason]);
        }
        $unavailable = $reason === 'unreachable' || $reason === 'misconfigured';

        return ['status' => $unavailable ? 503 : 400, 'message' => match ($reason) {
            'missing' => 'De beveiligingscontrole is niet uitgevoerd. Zet JavaScript aan, schakel een eventuele adblocker voor deze pagina uit en probeer het opnieuw.',
            'wrong_action' => 'De beveiligingscontrole hoort niet bij dit formulier. Laad de pagina opnieuw en probeer het nog eens.',
            'low_score' => 'We konden niet vaststellen dat je geen robot bent. Probeer het later opnieuw of neem contact met ons op.',
            'unreachable', 'misconfigured' => 'De beveiligingscontrole is nu niet beschikbaar. Probeer het over enkele minuten opnieuw.',
            default => 'De beveiligingscontrole is mislukt of verlopen. Probeer het opnieuw.',
        }];
    }

    /**
     * Puts this captcha's site key in a shop view model (the `shop.captcha` the forms read), replacing the storefront's.
     *
     * @param  array<mixed>  $model  The view model.
     * @return array<mixed> The view model with the site key of the new stack.
     */
    public function withKey(array $model): array
    {
        if (is_array($model['shop'] ?? null)) {
            $model['shop']['captcha'] = $this->siteKey();
        }

        return $model;
    }

    /**
     * Widens the page's Content-Security-Policy for Google reCAPTCHA while the captcha is on, as the storefront does.
     *
     * @param  Response  $response  The drawn page.
     * @return Response The same response.
     */
    public function allowScript(Response $response): Response
    {
        $policy = $response->headers->get('Content-Security-Policy');
        if ($this->siteKey() === '' || ! is_string($policy) || $policy === '' || str_contains($policy, 'https://www.google.com/recaptcha/')) {
            return $response;
        }
        $seen = [];
        $directives = [];
        foreach (explode('; ', $policy) as $directive) {
            $name = explode(' ', $directive)[0];
            $seen[$name] = true;
            $directives[] = isset(self::CSP_ADDITIONS[$name]) ? $directive.' '.implode(' ', self::CSP_ADDITIONS[$name]) : $directive;
        }
        foreach (self::CSP_ADDITIONS as $name => $sources) {
            if (! isset($seen[$name])) {
                $directives[] = $name.' '.implode(' ', $sources);
            }
        }
        $response->headers->set('Content-Security-Policy', implode('; ', $directives));

        return $response;
    }
}
