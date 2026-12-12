<?php

namespace App\Domains\Invoices\Visma;

use App\Domains\Invoices\InvoiceMath;
use App\Domains\Settings\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The settings of the Visma connection of the organisation (ADR 0051), all internal (only through /api/visma):
 * `visma` (article per revenue category, payment term, automatic, since, controls and the connected administration),
 * `vismaApp` (the own app registration at Visma) and `vismaSecrets` (client secret and refresh token, encrypted with
 * the app key; never in an answer). As in hub/backend/src/verkoop/visma.js.
 *
 * @phpstan-type VismaChoices array{articles: array<string, string>, terms_of_payment_id: string, auto_sync: bool, since: string, company_name: string, environment: string, connected_at: string, connected_by: string, paused: bool, parts: array{invoices: bool, credits: bool, customers: bool}, scopes: string}
 * @phpstan-type VismaApp array{client_id: string, environment: string, redirect_uri: string}
 */
final class VismaSettings
{
    /** The parts that can be switched off one by one, with their name in the log. */
    public const array PARTS = ['invoices' => 'Verkoopfacturen doorsturen', 'credits' => 'Creditfacturen doorsturen', 'customers' => 'Klanten aanmaken in Visma'];

    /** The return page in the SPA after signing in at Visma; it hands code and state to the API. */
    public const string CALLBACK_PATH = '/app/beheer/koppelingen/visma/terug';

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return VismaChoices
     */
    public function get(): array
    {
        return self::clean($this->settings->array('visma'));
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function save(array $values): void
    {
        $this->settings->set('visma', self::clean([...$this->get(), ...$values]));
    }

    /**
     * @return VismaApp
     */
    public function app(): array
    {
        return self::cleanApp($this->settings->array('vismaApp'));
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    public function saveApp(array $values): void
    {
        $this->settings->set('vismaApp', self::cleanApp($values));
    }

    /** The redirect URI that counts: the own one, else the public address of the app + the return page. */
    public function redirectUri(): string
    {
        $own = $this->app()['redirect_uri'];

        return $own !== '' ? $own : $this->defaultRedirectUri();
    }

    /** The redirect URI that follows from the public address of the app; empty without one. */
    public function defaultRedirectUri(): string
    {
        $base = $this->settings->string('appPublicUrl');
        $parts = parse_url($base);
        if ($base === '' || ! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        return self::cleanRedirect($parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').self::CALLBACK_PATH);
    }

    public function clientSecret(): string
    {
        return $this->secret('client_secret');
    }

    public function refreshToken(): string
    {
        return $this->secret('refresh_token');
    }

    public function setClientSecret(#[\SensitiveParameter] string $secret): void
    {
        $this->storeSecret('client_secret', $secret);
    }

    public function setRefreshToken(#[\SensitiveParameter] string $token): void
    {
        $this->storeSecret('refresh_token', $token);
    }

    /** Whether the own app registration is complete (client id and secret). */
    public function configured(): bool
    {
        return $this->app()['client_id'] !== '' && $this->clientSecret() !== '';
    }

    public function connected(): bool
    {
        return $this->refreshToken() !== '';
    }

    /**
     * A redirect URI: https, without credentials, ending on the return page of the SPA; anything else is empty.
     */
    public static function cleanRedirect(mixed $value): string
    {
        if (! is_string($value) || $value === '' || strlen($value) > 300) {
            return '';
        }
        $parts = parse_url(trim($value));
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return '';
        }
        $path = $parts['path'] ?? '';
        if (! str_ends_with($path, self::CALLBACK_PATH)) {
            return '';
        }

        return 'https://'.strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '').$path;
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return VismaChoices
     */
    public static function clean(array $raw): array
    {
        $articles = [];
        $rawArticles = is_array($raw['articles'] ?? null) ? $raw['articles'] : [];
        foreach (array_keys(InvoiceMath::GROUPS) as $group) {
            foreach (InvoiceMath::VAT_RATES as $rate) {
                $key = InvoiceMath::key($group, $rate);
                $id = self::guid($rawArticles[$key] ?? null);
                if ($id !== '') {
                    $articles[$key] = $id;
                }
            }
        }
        $parts = is_array($raw['parts'] ?? null) ? $raw['parts'] : [];
        $since = $raw['since'] ?? '';
        $scopes = array_filter(preg_split('/\s+/', self::text($raw['scopes'] ?? null, 300)) ?: [], static fn (string $scope): bool => preg_match('/^[\w:.-]{1,60}$/', $scope) === 1);
        $environment = $raw['environment'] ?? '';

        return [
            'articles' => $articles,
            'terms_of_payment_id' => self::guid($raw['terms_of_payment_id'] ?? null),
            'auto_sync' => ($raw['auto_sync'] ?? false) === true,
            'since' => is_string($since) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $since) === 1 ? $since : '',
            'company_name' => self::text($raw['company_name'] ?? null, 200),
            'environment' => in_array($environment, ['production', 'sandbox'], true) ? $environment : '',
            'connected_at' => self::text($raw['connected_at'] ?? null, 40),
            'connected_by' => self::text($raw['connected_by'] ?? null, 120),
            'paused' => ($raw['paused'] ?? false) === true,
            'parts' => [
                'invoices' => ($parts['invoices'] ?? true) !== false,
                'credits' => ($parts['credits'] ?? true) !== false,
                'customers' => ($parts['customers'] ?? true) !== false,
            ],
            'scopes' => implode(' ', $scopes),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return VismaApp
     */
    public static function cleanApp(array $raw): array
    {
        return [
            'client_id' => (string) preg_replace('/[^\w.:-]/', '', self::text($raw['client_id'] ?? null, 120)),
            'environment' => ($raw['environment'] ?? '') === 'production' ? 'production' : 'sandbox',
            'redirect_uri' => self::cleanRedirect($raw['redirect_uri'] ?? null),
        ];
    }

    /** Only a GUID (the ids of Visma); anything else is empty. */
    public static function guid(mixed $value): string
    {
        return is_string($value) && preg_match('/^[0-9a-fA-F-]{32,36}$/', $value) === 1 ? $value : '';
    }

    private static function text(mixed $value, int $length): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, $length) : '';
    }

    private function secret(string $name): string
    {
        $sealed = $this->settings->array('vismaSecrets')[$name] ?? null;
        if (! is_string($sealed) || $sealed === '') {
            return '';
        }
        try {
            return Crypt::decryptString($sealed);
        } catch (DecryptException) {
            return '';
        }
    }

    private function storeSecret(string $name, #[\SensitiveParameter] string $value): void
    {
        $secrets = $this->settings->array('vismaSecrets');
        $secrets[$name] = $value === '' ? '' : Crypt::encryptString($value);
        $this->settings->set('vismaSecrets', $secrets);
    }
}
