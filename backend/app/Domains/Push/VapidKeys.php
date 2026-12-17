<?php

namespace App\Domains\Push;

use App\Domains\Settings\PublicUrl;
use App\Domains\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/**
 * The VAPID key pair of the server (ADR 0153), kept in the internal setting `pushVapid`: the public key as base64url,
 * the private key encrypted with the app key. The pair is made on first use, so no server task is needed. Only the
 * public key ever leaves this class (to the app, which hands it to the phone's push service).
 */
final class VapidKeys
{
    /** How long a VAPID token is valid; push services accept at most 24 hours. */
    private const int TOKEN_HOURS = 12;

    /** @var array{private: string, public: string}|null */
    private ?array $keys = null;

    public function __construct(private readonly Settings $settings) {}

    /** The public key as base64url (the `applicationServerKey` of the app). */
    public function publicKey(): string
    {
        return WebPushCrypto::base64UrlEncode($this->keys()['public']);
    }

    /**
     * The Authorization header for one push service: `vapid t=<jwt>, k=<public key>` (RFC 8292).
     *
     * @param  string  $endpoint  address of the subscription; the token is for its origin only
     */
    public function authorization(string $endpoint): string
    {
        $parts = parse_url($endpoint);
        $host = is_array($parts) ? ($parts['host'] ?? '') : '';
        $audience = 'https://'.$host;
        $expires = CarbonImmutable::now()->addHours(self::TOKEN_HOURS)->getTimestamp();
        $token = WebPushCrypto::vapidToken($audience, $this->subject(), $expires, $this->keys());

        return 'vapid t='.$token.', k='.$this->publicKey();
    }

    /**
     * The contact in the token: the public address of the app (https). Apple refuses a token without a valid
     * contact, so without an https address the server's own host goes in as a mailto address.
     */
    private function subject(): string
    {
        $appUrl = config('app.url');
        $appUrl = is_string($appUrl) ? $appUrl : '';
        foreach ([$this->settings->string('appPublicUrl'), $appUrl] as $address) {
            $normalised = PublicUrl::normalise($address);
            if ($normalised !== null && str_starts_with($normalised, 'https://')) {
                return rtrim($normalised, '/');
            }
        }
        $host = parse_url($appUrl, PHP_URL_HOST);

        return 'mailto:beheer@'.(is_string($host) && $host !== '' ? $host : 'localhost');
    }

    /**
     * The key pair, made and stored on first use (under a lock, so two requests at once never make two pairs).
     *
     * @return array{private: string, public: string}
     */
    private function keys(): array
    {
        if ($this->keys !== null) {
            return $this->keys;
        }
        $stored = $this->read();
        if ($stored !== null) {
            return $this->keys = $stored;
        }

        $pair = null;
        Cache::lock('push-vapid-keys', 10)->block(5, function () use (&$pair): void {
            $stored = (new Settings)->get('pushVapid');
            $pair = is_array($stored) ? self::unseal($stored) : null;
            if ($pair !== null) {
                return;
            }
            $pair = WebPushCrypto::newKeyPair();
            $this->settings->set('pushVapid', [
                'public' => WebPushCrypto::base64UrlEncode($pair['public']),
                'private' => Crypt::encryptString(WebPushCrypto::base64UrlEncode($pair['private'])),
            ]);
        });
        if ($pair === null) {
            throw new RuntimeException('The VAPID key pair of the push notifications could not be made.');
        }

        return $this->keys = $pair;
    }

    /**
     * @return array{private: string, public: string}|null
     */
    private function read(): ?array
    {
        $stored = $this->settings->get('pushVapid');

        return is_array($stored) ? self::unseal($stored) : null;
    }

    /**
     * The key pair from the stored setting; null when it is missing or unreadable (another app key).
     *
     * @param  array<array-key, mixed>  $stored
     * @return array{private: string, public: string}|null
     */
    private static function unseal(array $stored): ?array
    {
        $public = is_string($stored['public'] ?? null) ? WebPushCrypto::base64UrlDecode($stored['public']) : null;
        if ($public === null || strlen($public) !== WebPushCrypto::PUBLIC_KEY_BYTES || ! is_string($stored['private'] ?? null)) {
            return null;
        }
        try {
            $private = WebPushCrypto::base64UrlDecode(Crypt::decryptString($stored['private']));
        } catch (DecryptException) {
            // The app key changed: the stored pair is lost and a new one is made. The phones notice the new public key
            // when the app opens and subscribe again (push.ts); old subscriptions are refused by their push service.
            return null;
        }
        if ($private === null || strlen($private) !== 32) {
            return null;
        }

        return ['private' => $private, 'public' => $public];
    }
}
