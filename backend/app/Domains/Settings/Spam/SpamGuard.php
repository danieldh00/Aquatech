<?php

namespace App\Domains\Settings\Spam;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Guards a public form against spam (ADR 0121), in the order the old app used: limits first, then the cheap checks, then
 * the captcha, and only then the work. Layers:
 * - honeypot `website`: a field people never see; filled = a bot (the caller answers as if it succeeded);
 * - fill time `form_ms`: milliseconds between opening and sending the form; faster than MIN_FILL_MS = a bot;
 * - limits per visitor and per e-mail address (ACTIONS, per hour);
 * - the invisible captcha (`captcha_token`), only while it is active (CaptchaSettings).
 *
 * The forms of the new stack itself send every signal (`required`). The Node shop calls the API from its server and
 * checks its own captcha (ADR 0048); its register, forgot-password and guest-checkout forms must send the honeypot and
 * the fill time (`required`), the captcha it does not relay (`captchaRequired` false). A refusal is audited without
 * the token and without personal data.
 */
final class SpamGuard
{
    /** Below this a form was not filled in by a person. */
    public const int MIN_FILL_MS = 2500;

    /** Per action: the captcha action name and the limits per hour per visitor and per e-mail address. */
    public const array ACTIONS = [
        'drawing_submit' => ['visitor' => 10, 'email' => 5],
        'register' => ['visitor' => 5, 'email' => 3],
        'forgot_password' => ['visitor' => 10, 'email' => 5],
        'checkout' => ['visitor' => 30, 'email' => 10],
        'quote_request' => ['visitor' => 10, 'email' => 10],
        'business_request' => ['visitor' => 5, 'email' => 3],
        'contact' => ['visitor' => 5, 'email' => 3],
    ];

    public function __construct(private readonly CaptchaVerifier $captcha, private readonly AuditLog $audit) {}

    /**
     * Checks one submission. Returns null when it may go on, otherwise the refusal (with `silent` for the honeypot).
     *
     * @param  string  $visitor  who sends it: the client address, or the visitor id of the shop
     * @param  bool  $required  the form itself sends the signals (true) or a trusted server relays them when it has them (false)
     * @param  bool|null  $captchaRequired  whether the captcha token is required too; null follows `$required`. The Node shop checks its
     *                                      own captcha and does not relay the token (a token can be verified once), so it passes false
     * @return array{status: int, error: string, message: string, silent: bool}|null
     */
    public function check(Request $request, string $action, string $visitor, ?string $email, bool $required, ?bool $captchaRequired = null): ?array
    {
        $limits = self::ACTIONS[$action] ?? ['visitor' => 10, 'email' => 5];
        $keys = ["spam:{$action}:visitor:".hash('sha256', $visitor) => $limits['visitor']];
        if ($email !== null && $email !== '') {
            $keys["spam:{$action}:email:".hash('sha256', mb_strtolower(trim($email)))] = $limits['email'];
        }
        foreach ($keys as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return ['status' => 429, 'error' => 'rate_limited', 'message' => 'Te veel pogingen. Probeer het over een uur opnieuw.', 'silent' => false];
            }
        }
        foreach (array_keys($keys) as $key) {
            RateLimiter::hit($key, 3600);
        }

        $honeypot = $request->input('website');
        if (is_string($honeypot) && trim($honeypot) !== '') {
            return $this->refuse($action, 'honeypot', 422, 'spam', 'Je bericht is niet verstuurd.', true);
        }

        $elapsed = $request->input('form_ms');
        $hasElapsed = is_int($elapsed) || (is_string($elapsed) && ctype_digit($elapsed));
        if (($required && ! $hasElapsed) || ($hasElapsed && (int) $elapsed < self::MIN_FILL_MS)) {
            return $this->refuse($action, 'too_fast', 422, 'too_fast', 'Het formulier is te snel verstuurd. Wacht een paar seconden en probeer het opnieuw.', false);
        }

        if (! ($captchaRequired ?? $required) && ! $request->has('captcha_token')) {
            return null;
        }
        $outcome = $this->captcha->check($action, $request->input('captcha_token'), $request->ip());
        if ($outcome['ok']) {
            if (($outcome['degraded'] ?? false) === true) {
                $this->audit->record('captcha_onbereikbaar', null, ['actie' => $action, 'reden' => $outcome['reason']]);
            }

            return null;
        }
        if (($outcome['degraded'] ?? false) === true) {
            return $this->refuse($action, $outcome['reason'], 503, 'captcha_unavailable', 'De beveiligingscontrole is nu niet beschikbaar. Probeer het over enkele minuten opnieuw.', false, 'captcha_geweigerd');
        }
        $message = match ($outcome['reason']) {
            'missing' => 'De beveiligingscontrole is niet uitgevoerd. Zet JavaScript aan, schakel een eventuele adblocker voor deze pagina uit en probeer het opnieuw.',
            'wrong_action' => 'De beveiligingscontrole hoort niet bij dit formulier. Laad de pagina opnieuw en probeer het nog eens.',
            'low_score' => 'We konden niet vaststellen dat je geen robot bent. Probeer het later opnieuw of neem contact met ons op.',
            default => 'De beveiligingscontrole is mislukt of verlopen. Probeer het opnieuw.',
        };

        return $this->refuse($action, $outcome['reason'], 400, 'captcha_failed', $message, false, 'captcha_geweigerd');
    }

    /**
     * @param  array{status: int, error: string, message: string}  $refusal
     */
    public static function response(array $refusal): JsonResponse
    {
        return new JsonResponse(['error' => $refusal['error'], 'code' => $refusal['error'], 'message' => $refusal['message']], $refusal['status']);
    }

    /**
     * @return array{status: int, error: string, message: string, silent: bool}
     */
    private function refuse(string $action, string $reason, int $status, string $error, string $message, bool $silent, string $event = 'spam_geweigerd'): array
    {
        // Never the token, the address or the form content: only what was refused and why.
        $this->audit->record($event, null, ['actie' => $action, 'reden' => $reason]);

        return ['status' => $status, 'error' => $error, 'message' => $message, 'silent' => $silent];
    }
}
