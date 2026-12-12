<?php

namespace App\Domains\Mail;

use App\Domains\Settings\Settings;
use App\Support\Legacy\LegacySchema;
use RuntimeException;

/**
 * Takes the Microsoft Graph settings of the old app over (ADR 0047): `mailServer` (tenant, client, sender) and the
 * encrypted secret `mailGraphSecret`. The old app encrypts secrets with AES-256-GCM under a key derived from its master
 * key (hub/backend/src/beveiliging/vault.js: HKDF-SHA256, info `aquatech:velden`, AAD `<tenant>:<key>`); here they
 * are decrypted with that master key and stored encrypted with the key of this app. The secret is never printed.
 */
final class LegacyMailImport
{
    /** Info string of the old vault for the key of settings fields. */
    private const string FIELD_KEY_INFO = 'aquatech:velden';

    /**
     * Reads the old values and, unless dry-run, stores them. `secret` is `imported`, `missing` (none in the old app),
     * `no_key` (no master key given) or `unreadable`.
     *
     * @return array{mode: string, tenant: bool, client: bool, sender: bool, secret: string, written: bool}
     */
    public function run(LegacySchema $legacy, string $tenantId, ?string $masterKey, bool $dryRun): array
    {
        $server = $this->value($legacy, $tenantId, 'mailServer');
        $server = is_array($server) ? $server : [];
        $mode = is_string($server['mode'] ?? null) ? $server['mode'] : 'smtp';
        $values = [
            'mailGraphTenantId' => self::matching($server['graphTenantId'] ?? null, MailPatterns::TENANT, 100),
            'mailGraphClientId' => self::matching($server['graphClientId'] ?? null, MailPatterns::GUID, 36),
            'mailSender' => self::matching(self::address($server['from'] ?? null), MailPatterns::ADDRESS, 200),
        ];

        $secret = null;
        $sealed = $this->value($legacy, $tenantId, 'mailGraphSecret');
        $sealedText = is_array($sealed) && is_string($sealed['enc'] ?? null) ? $sealed['enc'] : null;
        if ($sealedText === null) {
            $secretState = 'missing';
        } elseif ($masterKey === null) {
            $secretState = 'no_key';
        } else {
            $secret = self::open($sealedText, $masterKey, $tenantId.':mailGraphSecret');
            $secretState = $secret === null || mb_strlen($secret) < 8 || mb_strlen($secret) > 300 ? 'unreadable' : 'imported';
        }

        $complete = $values['mailGraphTenantId'] !== null && $values['mailGraphClientId'] !== null && $values['mailSender'] !== null;
        $written = false;
        if (! $dryRun && $complete) {
            $settings = new Settings;
            foreach ($values as $key => $value) {
                $settings->set($key, $value);
            }
            if ($secretState === 'imported') {
                $settings->set('mailGraphSecret', $secret);
            }
            $written = true;
        }

        return [
            'mode' => $mode,
            'tenant' => $values['mailGraphTenantId'] !== null,
            'client' => $values['mailGraphClientId'] !== null,
            'sender' => $values['mailSender'] !== null,
            'secret' => $secretState,
            'written' => $written,
        ];
    }

    /**
     * Reads a 32-byte master key as the old app accepts it: 64 hex characters or base64.
     */
    public static function parseMasterKey(string $raw): string
    {
        $text = trim($raw);
        if (preg_match('/^[0-9a-f]{64}$/i', $text) === 1) {
            return (string) hex2bin($text);
        }
        $decoded = base64_decode($text, true);
        if ($decoded !== false && strlen($decoded) === 32) {
            return $decoded;
        }

        throw new RuntimeException('De hoofdsleutel moet 32 bytes zijn (64 hex-tekens of base64).');
    }

    /**
     * Decrypts a value of the old vault (`v1:iv:tag:ciphertext`, base64url); null when it does not open.
     */
    public static function open(string $sealed, string $masterKey, string $context): ?string
    {
        $parts = explode(':', $sealed);
        if (count($parts) !== 4 || $parts[0] !== 'v1') {
            return null;
        }
        [, $iv, $tag, $ciphertext] = array_map(self::base64Url(...), $parts);
        if ($iv === null || $tag === null || $ciphertext === null || strlen($tag) !== 16) {
            return null;
        }
        $key = hash_hkdf('sha256', $masterKey, 32, self::FIELD_KEY_INFO);
        $plain = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $context);
        if ($plain === false) {
            return null;
        }

        return $plain;
    }

    /**
     * Encrypts like the old vault; only for tests that build an old database.
     */
    public static function seal(string $plain, string $masterKey, string $context): string
    {
        $key = hash_hkdf('sha256', $masterKey, 32, self::FIELD_KEY_INFO);
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = (string) openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $context);

        return implode(':', ['v1', ...array_map(static fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '='), [$iv, $tag, $ciphertext])]);
    }

    private static function base64Url(string $text): ?string
    {
        $decoded = base64_decode(strtr($text, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }

    /** The decoded JSON value of a setting of the old app (column `value` is JSON text). */
    private function value(LegacySchema $legacy, string $tenantId, string $key): mixed
    {
        $raw = $legacy->table('settings')->where('tenant_id', $tenantId)->where('key', $key)->value('value');

        return is_string($raw) ? json_decode($raw, true) : null;
    }

    /** `Name <address>` or `address` → the address (as parseSender in the old app). */
    private static function address(mixed $from): ?string
    {
        if (! is_string($from)) {
            return null;
        }
        $text = trim($from);
        if (preg_match('/^(.*?)<([^<>]+)>\s*$/', $text, $match) === 1) {
            return trim($match[2]);
        }

        return $text;
    }

    private static function matching(mixed $value, string $pattern, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $text = trim($value);

        return $text !== '' && mb_strlen($text) <= $max && preg_match($pattern, $text) === 1 ? $text : null;
    }
}
