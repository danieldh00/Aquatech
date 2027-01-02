<?php

namespace App\Domains\Push;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The phones of a staff member that receive push notifications (Melding: TAK-0146). A phone is known by the address
 * of its push service; the server only ever sends to the push services of the big browsers (PUSH_HOSTS), so an address
 * typed by hand can never make the server call another host (no SSRF). One phone belongs to one user: when someone
 * else signs in on it, the phone moves to that user.
 */
final class PushDevices
{
    /** At most this many phones per user; the oldest goes when a new one comes. */
    public const int MAX_PER_USER = 10;

    public const int MAX_ENDPOINT = 1000;

    /** Hosts of the push services of Chrome/Android, Firefox and Safari/iPhone; a leading dot = any subdomain. */
    private const array PUSH_HOSTS = ['fcm.googleapis.com', 'android.googleapis.com', '.push.services.mozilla.com', '.push.apple.com'];

    /** Edge on a pc: each server has a name of its own, so the outgoing filter (egress.conf) cannot let it through (Melding: TAK-0666). */
    private const string EDGE_HOST = '.notify.windows.com';

    /**
     * Whether the address is an https address of a known push service, without user, password or another port.
     */
    public static function allowedEndpoint(string $endpoint): bool
    {
        if (strlen($endpoint) > self::MAX_ENDPOINT || preg_match('/[\s\\\\]/', $endpoint) === 1) {
            return false;
        }
        $parts = parse_url($endpoint);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && $parts['port'] !== 443)) {
            return false;
        }
        $host = strtolower($parts['host'] ?? '');
        foreach (self::PUSH_HOSTS as $allowed) {
            if (str_starts_with($allowed, '.') ? str_ends_with($host, $allowed) && strlen($host) > strlen($allowed) : $host === $allowed) {
                return true;
            }
        }

        return false;
    }

    /**
     * Stores (or refreshes) the phone of this user.
     *
     * @throws ValidationException when the address or keys are not usable
     */
    public function register(User $user, string $endpoint, string $p256dh, string $auth, string $label): PushSubscription
    {
        if (str_ends_with(strtolower((string) parse_url($endpoint, PHP_URL_HOST)), self::EDGE_HOST)) {
            throw ValidationException::withMessages(['endpoint' => 'Meldingen werken niet in Edge op een computer. Gebruik Chrome of Firefox, of zet ze aan op je telefoon.']);
        }
        if (! self::allowedEndpoint($endpoint)) {
            throw ValidationException::withMessages(['endpoint' => 'Dit adres hoort niet bij een bekende pushdienst.']);
        }
        $public = WebPushCrypto::base64UrlDecode($p256dh);
        $secret = WebPushCrypto::base64UrlDecode($auth);
        if ($public === null || strlen($public) !== WebPushCrypto::PUBLIC_KEY_BYTES || $public[0] !== "\x04") {
            throw ValidationException::withMessages(['keys.p256dh' => 'De sleutel van de telefoon is ongeldig.']);
        }
        if ($secret === null || strlen($secret) !== WebPushCrypto::AUTH_SECRET_BYTES) {
            throw ValidationException::withMessages(['keys.auth' => 'De sleutel van de telefoon is ongeldig.']);
        }
        try {
            WebPushCrypto::publicKey($public);
        } catch (\RuntimeException) {
            throw ValidationException::withMessages(['keys.p256dh' => 'De sleutel van de telefoon is ongeldig.']);
        }

        return DB::transaction(function () use ($user, $endpoint, $public, $secret, $label): PushSubscription {
            User::query()->whereKey($user->id)->lockForUpdate()->first(['id']);
            $hash = hash('sha256', $endpoint);
            $row = PushSubscription::query()->where('endpoint_hash', $hash)->lockForUpdate()
                ->first([...PushSubscription::DESCRIPTION, 'p256dh', 'auth']) ?? new PushSubscription;
            // A phone moves to another user only with its own keys: knowing the address alone must not let a user take
            // over (and silence) a colleague's phone. The same browser keeps its keys when someone else signs in.
            if ($row->exists && $row->user_id !== $user->id && ! self::sameKeys($row, $public, $secret)) {
                throw ValidationException::withMessages(['endpoint' => 'Deze telefoon is al aangemeld voor iemand anders.']);
            }
            $row->forceFill([
                'user_id' => $user->id,
                'endpoint_hash' => $hash,
                'endpoint' => Crypt::encryptString($endpoint),
                'p256dh' => Crypt::encryptString(WebPushCrypto::base64UrlEncode($public)),
                'auth' => Crypt::encryptString(WebPushCrypto::base64UrlEncode($secret)),
                'label' => mb_substr(trim($label) !== '' ? trim($label) : 'Telefoon', 0, 80),
            ])->save();
            $surplus = PushSubscription::query()->where('user_id', $user->id)->orderByDesc('updated_at')->orderByDesc('id')
                ->skip(self::MAX_PER_USER)->take(100)->pluck('id')->all();
            if ($surplus !== []) {
                PushSubscription::query()->whereIn('id', $surplus)->delete();
            }

            return $row;
        });
    }

    /** Forgets the phone of this user (the app turned notifications off); another user's phone stays. */
    public function remove(User $user, string $endpoint): bool
    {
        return PushSubscription::query()->where('user_id', $user->id)->where('endpoint_hash', hash('sha256', $endpoint))->delete() > 0;
    }

    /**
     * Forgets every phone of this user, when all sessions end (a lost phone). A phone that is still in use registers itself again
     * the next time the app opens on it.
     */
    public function forgetAll(string $userId): void
    {
        PushSubscription::query()->where('user_id', $userId)->delete();
    }

    /** Whether this phone (by its address) is registered for this user. */
    public function has(User $user, string $endpoint): bool
    {
        return PushSubscription::query()->where('user_id', $user->id)->where('endpoint_hash', hash('sha256', $endpoint))->exists();
    }

    public function count(User $user): int
    {
        return PushSubscription::query()->where('user_id', $user->id)->count();
    }

    /**
     * The decrypted address and keys of one phone; null when it is gone or unreadable (another app key).
     *
     * @return array{endpoint: string, p256dh: string, auth: string}|null
     */
    public function secretsOf(PushSubscription $row): ?array
    {
        try {
            $endpoint = Crypt::decryptString($row->endpoint);
            $public = WebPushCrypto::base64UrlDecode(Crypt::decryptString($row->p256dh));
            $secret = WebPushCrypto::base64UrlDecode(Crypt::decryptString($row->auth));
        } catch (DecryptException) {
            return null;
        }
        if ($public === null || $secret === null || ! self::allowedEndpoint($endpoint)) {
            return null;
        }

        return ['endpoint' => $endpoint, 'p256dh' => $public, 'auth' => $secret];
    }

    /** Whether the stored keys of a subscription are these keys. */
    private static function sameKeys(PushSubscription $row, string $public, string $secret): bool
    {
        $public64 = $row->getAttribute('p256dh');
        $secret64 = $row->getAttribute('auth');
        if (! is_string($public64) || ! is_string($secret64)) {
            return false;
        }
        try {
            $storedPublic = WebPushCrypto::base64UrlDecode(Crypt::decryptString($public64));
            $storedSecret = WebPushCrypto::base64UrlDecode(Crypt::decryptString($secret64));
        } catch (DecryptException) {
            return false;
        }

        return $storedPublic !== null && $storedSecret !== null && hash_equals($storedPublic, $public) && hash_equals($storedSecret, $secret);
    }
}
