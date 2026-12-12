<?php

namespace App\Domains\Settings\Spam;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Checks the token of a form at the provider (ADR 0121): Cloudflare Turnstile or Google reCAPTCHA v3, through the
 * `uitgang` allowlist. Same outcomes as the old app (hub/backend/src/beveiliging/captcha.js): a missing, failed or
 * wrong-action token is refused; an unreachable provider or a refused secret follows `on_unreachable` (allow = pass,
 * the other defences still hold; block = refuse). Without an active captcha every check passes without a call.
 */
final class CaptchaVerifier
{
    /** Fixed addresses, never from input (no SSRF). */
    public const array URLS = [
        CaptchaSettings::RECAPTCHA => 'https://www.google.com/recaptcha/api/siteverify',
        CaptchaSettings::TURNSTILE => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
    ];

    private const int TIMEOUT_SECONDS = 4;

    /** Error codes that point at our side (wrong or missing secret): not the visitor's fault. */
    private const array CONFIGURATION_ERRORS = ['missing-input-secret', 'invalid-input-secret'];

    public function __construct(private readonly CaptchaSettings $settings) {}

    /**
     * @return array{ok: bool, reason: string, degraded?: bool, score?: float|null}
     *                                                                              reason: skipped|passed|missing|failed|wrong_action|low_score|unreachable|misconfigured
     */
    public function check(string $action, mixed $token, ?string $remoteIp): array
    {
        if (! $this->settings->active()) {
            return ['ok' => true, 'reason' => 'skipped'];
        }
        $config = $this->settings->config();
        $clean = is_string($token) ? trim($token) : '';
        if ($clean === '' || strlen($clean) > 4096) {
            return ['ok' => false, 'reason' => 'missing'];
        }
        $body = $this->ask($config['provider'], $this->settings->secret(), $clean, $remoteIp);
        if ($body === null) {
            return $this->unreachable($config, 'unreachable');
        }
        $errors = self::errors($body);
        if (array_intersect($errors, self::CONFIGURATION_ERRORS) !== []) {
            return $this->unreachable($config, 'misconfigured');
        }
        if (($body['success'] ?? false) !== true) {
            return ['ok' => false, 'reason' => 'failed'];
        }
        // reCAPTCHA always returns the action; Turnstile only when the widget was given one (we always give one).
        $returned = is_string($body['action'] ?? null) ? $body['action'] : '';
        if ($returned !== $action && ! ($config['provider'] === CaptchaSettings::TURNSTILE && $returned === '')) {
            return ['ok' => false, 'reason' => 'wrong_action'];
        }
        if ($config['provider'] === CaptchaSettings::RECAPTCHA) {
            $score = is_numeric($body['score'] ?? null) ? (float) $body['score'] : null;
            if ($score === null || $score < $config['min_score']) {
                return ['ok' => false, 'reason' => 'low_score', 'score' => $score];
            }

            return ['ok' => true, 'reason' => 'passed', 'score' => $score];
        }

        return ['ok' => true, 'reason' => 'passed'];
    }

    /**
     * Whether the provider knows a secret, with a dummy token: the provider answers "invalid-input-response" when the
     * secret is right and "invalid-input-secret" when it is wrong. Nothing is stored.
     *
     * @return 'ok'|'invalid'|'unreachable'
     */
    public function checkSecret(string $provider, string $secret): string
    {
        $body = $this->ask($provider, $secret, 'aquatech-sleutelcontrole', null);
        if ($body === null) {
            return 'unreachable';
        }
        $errors = self::errors($body);

        return array_intersect($errors, self::CONFIGURATION_ERRORS) === [] ? 'ok' : 'invalid';
    }

    /**
     * @return array<array-key, mixed>|null the answer, or null when the provider could not be reached or gave no JSON
     */
    private function ask(string $provider, string $secret, string $token, ?string $remoteIp): ?array
    {
        $form = ['secret' => $secret, 'response' => $token];
        if ($remoteIp !== null && $remoteIp !== '') {
            $form['remoteip'] = $remoteIp;
        }
        try {
            $response = Http::asForm()->acceptJson()->timeout(self::TIMEOUT_SECONDS)->withoutRedirecting()
                ->post(self::URLS[$provider] ?? self::URLS[CaptchaSettings::RECAPTCHA], $form);
        } catch (ConnectionException) {
            return null;
        }
        if (! $response->successful()) {
            return null;
        }
        $body = $response->json();

        return is_array($body) ? $body : null;
    }

    /**
     * The error codes of an answer (strings only).
     *
     * @param  array<array-key, mixed>  $body
     * @return list<string>
     */
    private static function errors(array $body): array
    {
        $codes = $body['error-codes'] ?? null;

        return is_array($codes) ? array_values(array_filter($codes, is_string(...))) : [];
    }

    /**
     * @param  array{on_unreachable: string}  $config
     * @return array{ok: bool, reason: string, degraded: bool}
     */
    private function unreachable(array $config, string $reason): array
    {
        return ['ok' => $config['on_unreachable'] !== 'block', 'reason' => $reason, 'degraded' => true];
    }
}
