<?php

namespace App\Domains\Settings\Spam;

use App\Domains\Settings\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The invisible captcha of the public forms (ADR 0121): provider (Cloudflare Turnstile or Google reCAPTCHA v3), site
 * key, lowest score (reCAPTCHA only) and what happens when the provider cannot be reached, in the internal setting
 * `captcha`. The secret stays encrypted in the same setting and never leaves the server. The emergency switch
 * CAPTCHA_DISABLED=1 in the server environment switches every check off (for a wrong key that blocks the forms).
 *
 * @phpstan-type CaptchaConfig array{enabled: bool, provider: string, site_key: string, min_score: float, on_unreachable: string}
 */
final class CaptchaSettings
{
    public const string KEY = 'captcha';

    public const string TURNSTILE = 'turnstile';

    public const string RECAPTCHA = 'recaptcha';

    /** Cloudflare Turnstile is the advised provider: no tracking cookies, no score to tune. */
    public const array PROVIDERS = [self::TURNSTILE, self::RECAPTCHA];

    /** A site key of reCAPTCHA starts with 6L and is 40 characters long; one of Turnstile starts with 0x. */
    public const array SITE_KEY_PATTERNS = [
        self::RECAPTCHA => '/^6L[A-Za-z0-9_-]{38}$/',
        self::TURNSTILE => '/^0x[A-Za-z0-9_-]{16,64}$/',
    ];

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return CaptchaConfig
     */
    public function config(): array
    {
        return self::clean($this->settings->array(self::KEY));
    }

    public function secret(): string
    {
        $stored = $this->settings->array(self::KEY)['secret'] ?? null;
        if (! is_string($stored) || $stored === '') {
            return '';
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return '';
        }
    }

    /** Switched on, with a valid site key and a secret, and not switched off by the emergency switch. */
    public function active(): bool
    {
        if (self::switchedOff()) {
            return false;
        }
        $config = $this->config();

        return $config['enabled'] && $config['site_key'] !== '' && $this->secret() !== '';
    }

    /**
     * What a browser may know: provider and site key, only while the captcha is active. Never the secret.
     *
     * @return array{provider: string, site_key: string}|null
     */
    public function publicView(): ?array
    {
        if (! $this->active()) {
            return null;
        }
        $config = $this->config();

        return ['provider' => $config['provider'], 'site_key' => $config['site_key']];
    }

    /**
     * The setting as Beheer shows it: never the secret, only whether it is set.
     *
     * @return array<string, mixed>
     */
    public function view(): array
    {
        return [...$this->config(), 'secret_set' => $this->secret() !== '', 'active' => $this->active(), 'switched_off' => self::switchedOff()];
    }

    /**
     * Stores validated input. An empty or missing secret keeps the stored one, unless the provider changes: a secret
     * of the other provider never works, so it is dropped then.
     *
     * @param  CaptchaConfig  $config
     */
    public function save(array $config, ?string $secret): void
    {
        $current = $this->settings->array(self::KEY);
        $stored = $current['secret'] ?? null;
        $value = self::clean($config);
        $sameProvider = ($current['provider'] ?? self::RECAPTCHA) === $value['provider'];
        if ($secret !== null && $secret !== '') {
            $value['secret'] = Crypt::encryptString($secret);
        } elseif ($sameProvider && is_string($stored) && $stored !== '') {
            $value['secret'] = $stored;
        }
        $this->settings->set(self::KEY, $value);
    }

    public static function switchedOff(): bool
    {
        // Read from the process environment (set in the compose file), not from config: it must work with a cached config too.
        return getenv('CAPTCHA_DISABLED') === '1';
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return CaptchaConfig
     */
    public static function clean(array $raw): array
    {
        $provider = in_array($raw['provider'] ?? null, self::PROVIDERS, true) ? (string) $raw['provider'] : self::RECAPTCHA;
        $siteKey = is_string($raw['site_key'] ?? null) ? trim($raw['site_key']) : '';
        $score = is_numeric($raw['min_score'] ?? null) ? (float) $raw['min_score'] : 0.5;

        return [
            'enabled' => ($raw['enabled'] ?? false) === true,
            'provider' => $provider,
            'site_key' => preg_match(self::SITE_KEY_PATTERNS[$provider], $siteKey) === 1 ? $siteKey : '',
            // reCAPTCHA v3 gives 0.0 (surely a robot) to 1.0 (surely a human); 0.5 is the advised start.
            'min_score' => round(min(0.9, max(0.1, $score)), 1),
            'on_unreachable' => ($raw['on_unreachable'] ?? null) === 'block' ? 'block' : 'allow',
        ];
    }
}
