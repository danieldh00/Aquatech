<?php

namespace App\Domains\Push;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * The cryptography of Web Push (ADR 0153), on PHP's own openssl and hash functions, without a library:
 * - the message is encrypted for one phone with RFC 8291 (ECDH on P-256, HKDF-SHA-256, AES-128-GCM, the "aes128gcm"
 *   content coding of RFC 8188 with one record);
 * - the server proves who it is with VAPID (RFC 8292): a JWT signed with ES256.
 * Keys travel as base64url: a public key as the 65-byte uncompressed point, a private key as its 32-byte scalar.
 * `WebPushCryptoTest` checks this class against the test vector of RFC 8291 appendix A.
 */
final class WebPushCrypto
{
    /** Bytes of an uncompressed P-256 point (0x04 || x || y). */
    public const int PUBLIC_KEY_BYTES = 65;

    public const int AUTH_SECRET_BYTES = 16;

    /** Record size of the single record (RFC 8188); larger than any message the app sends. */
    private const int RECORD_SIZE = 4096;

    /** DER prefix of a SubjectPublicKeyInfo for an uncompressed P-256 point (id-ecPublicKey, prime256v1). */
    private const string SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /**
     * Encrypts a message for one phone (RFC 8291). The salt and the server's one-time key pair are new for every
     * message; a test may pass them to check against the RFC.
     *
     * @param  string  $userAgentPublic  the phone's public key (65 bytes, raw)
     * @param  string  $authSecret  the phone's auth secret (16 bytes, raw)
     * @param  array{private: string, public: string}|null  $serverKeys  one-time key pair (raw); null = a new one
     * @return string the request body (header + one encrypted record)
     */
    public static function encrypt(string $payload, string $userAgentPublic, string $authSecret, ?string $salt = null, ?array $serverKeys = null): string
    {
        if (strlen($userAgentPublic) !== self::PUBLIC_KEY_BYTES || $userAgentPublic[0] !== "\x04" || strlen($authSecret) !== self::AUTH_SECRET_BYTES) {
            throw new RuntimeException('Invalid push subscription keys.');
        }
        $salt ??= random_bytes(16);
        $serverKeys ??= self::newKeyPair();
        $serverPrivate = self::privateKey($serverKeys['private'], $serverKeys['public']);
        $shared = openssl_pkey_derive(self::publicKey($userAgentPublic), $serverPrivate);
        if (! is_string($shared) || strlen($shared) !== 32) {
            throw new RuntimeException('ECDH failed for the push subscription.');
        }

        // RFC 8291 section 3.4: IKM from the shared secret and the auth secret, then key and nonce from the salt.
        $keyInfo = "WebPush: info\x00".$userAgentPublic.$serverKeys['public'];
        $inputKey = hash_hkdf('sha256', $shared, 32, $keyInfo, $authSecret);
        $contentKey = hash_hkdf('sha256', $inputKey, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $inputKey, 12, "Content-Encoding: nonce\x00", $salt);

        // One record: the message plus the delimiter 0x02 of the last record, no padding.
        $tag = '';
        $cipher = openssl_encrypt($payload."\x02", 'aes-128-gcm', $contentKey, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if (! is_string($cipher)) {
            throw new RuntimeException('Encrypting the push message failed.');
        }

        return $salt.pack('N', self::RECORD_SIZE).chr(self::PUBLIC_KEY_BYTES).$serverKeys['public'].$cipher.$tag;
    }

    /**
     * A new P-256 key pair.
     *
     * @return array{private: string, public: string} raw scalar (32 bytes) and uncompressed point (65 bytes)
     */
    public static function newKeyPair(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        if (! is_array($details) || ! isset($details['ec']) || ! is_array($details['ec'])) {
            throw new RuntimeException('Could not make a P-256 key pair.');
        }
        $ec = $details['ec'];

        return [
            'private' => self::pad(self::bytes($ec['d'] ?? null)),
            'public' => "\x04".self::pad(self::bytes($ec['x'] ?? null)).self::pad(self::bytes($ec['y'] ?? null)),
        ];
    }

    /**
     * A VAPID JWT (RFC 8292) for one push service, signed with ES256 by the server's key pair.
     *
     * @param  string  $audience  origin of the push service (https://host)
     * @param  string  $subject  contact of the sender: an https address or mailto:
     * @param  array{private: string, public: string}  $keys  the server's VAPID key pair (raw)
     */
    public static function vapidToken(string $audience, string $subject, int $expiresAt, array $keys): string
    {
        $header = self::base64UrlEncode((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = self::base64UrlEncode((string) json_encode(['aud' => $audience, 'exp' => $expiresAt, 'sub' => $subject], JSON_UNESCAPED_SLASHES));
        $signed = $header.'.'.$claims;
        $der = '';
        if (! openssl_sign($signed, $der, self::privateKey($keys['private'], $keys['public']), OPENSSL_ALGO_SHA256) || ! is_string($der)) {
            throw new RuntimeException('Signing the VAPID token failed.');
        }

        return $signed.'.'.self::base64UrlEncode(self::rawSignature($der));
    }

    /** The public key of the phone or of the server as an openssl key. */
    public static function publicKey(string $point): OpenSSLAsymmetricKey
    {
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode((string) hex2bin(self::SPKI_PREFIX).$point), 64, "\n")."-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);
        if ($key === false) {
            throw new RuntimeException('Invalid P-256 public key.');
        }

        return $key;
    }

    /** A private key from its raw scalar and public point. */
    private static function privateKey(string $scalar, string $point): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['ec' => ['curve_name' => 'prime256v1', 'd' => $scalar, 'x' => substr($point, 1, 32), 'y' => substr($point, 33, 32)]]);
        if ($key === false) {
            throw new RuntimeException('Invalid P-256 private key.');
        }

        return $key;
    }

    /** An ECDSA signature from DER (SEQUENCE of two INTEGERs) to the 64 bytes r || s that JWT expects. */
    public static function rawSignature(string $der): string
    {
        $offset = 2;
        if (ord($der[1]) & 0x80) {
            $offset += ord($der[1]) & 0x7F;
        }
        $parts = [];
        for ($i = 0; $i < 2; $i++) {
            if (($der[$offset] ?? '') !== "\x02") {
                throw new RuntimeException('Unexpected ECDSA signature.');
            }
            $length = ord($der[$offset + 1]);
            $parts[] = self::pad(ltrim(substr($der, $offset + 2, $length), "\x00"));
            $offset += 2 + $length;
        }

        return $parts[0].$parts[1];
    }

    public static function base64UrlEncode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /** Decodes base64url (with or without padding); null when it is not valid. */
    public static function base64UrlDecode(string $text): ?string
    {
        if (preg_match('/^[A-Za-z0-9_-]*={0,2}$/', $text) !== 1) {
            return null;
        }
        $bytes = base64_decode(strtr(rtrim($text, '='), '-_', '+/'), true);

        return $bytes === false ? null : $bytes;
    }

    /** A big-endian number left-padded to 32 bytes. */
    private static function pad(string $bytes): string
    {
        if (strlen($bytes) > 32) {
            throw new RuntimeException('Number too large for P-256.');
        }

        return str_pad($bytes, 32, "\x00", STR_PAD_LEFT);
    }

    private static function bytes(mixed $value): string
    {
        return is_string($value) ? $value : throw new RuntimeException('Key part missing.');
    }
}
