<?php

namespace App\Domains\Auth;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * Password hashes of the old app (ADR 0085): `scrypt$N$r$p$salt$hash` (base64url), made by Node's crypto.scrypt. PHP
 * has no scrypt with these parameters, so the check runs the same Node crypto (resources/auth/scrypt-check.mjs, Node
 * is in the image for the planner). Only until the first sign-in: after a match the password is hashed again with the
 * standard hasher of this app.
 */
final class LegacyPassword
{
    /** Shape of an old hash, with bounds on the cost so a crafted value cannot make the check run for long. */
    private const string PATTERN = '/^scrypt\$(\d{4,7})\$([1-9]|1[0-6])\$([1-4])\$[A-Za-z0-9_-]{16,64}\$[A-Za-z0-9_-]{32,128}$/';

    private const int MAX_COST = 1 << 20;

    public static function isLegacy(?string $hash): bool
    {
        return is_string($hash) && str_starts_with($hash, 'scrypt$');
    }

    /** Whether the hash has the format of the old app with a cost this check accepts. */
    public static function isValidHash(string $hash): bool
    {
        if (preg_match(self::PATTERN, $hash, $match) !== 1) {
            return false;
        }
        $cost = (int) $match[1];

        return $cost >= 1024 && $cost <= self::MAX_COST && ($cost & ($cost - 1)) === 0;
    }

    public static function check(string $password, string $hash): bool
    {
        if (! self::isValidHash($hash) || strlen($password) > 1024) {
            return false;
        }
        $result = Process::timeout(10)
            ->env(['NODE_OPTIONS' => '--max-old-space-size=64'])
            ->input((string) json_encode(['password' => $password, 'hash' => $hash]))
            ->run([Config::string('planner.node'), resource_path('auth/scrypt-check.mjs')]);
        if (! $result->successful()) {
            Log::warning('auth: controle oud wachtwoord mislukt', ['exit' => $result->exitCode()]);

            return false;
        }

        return hash_equals('1', trim($result->output()));
    }
}
