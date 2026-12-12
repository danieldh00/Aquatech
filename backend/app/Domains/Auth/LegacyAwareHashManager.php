<?php

namespace App\Domains\Auth;

use Illuminate\Hashing\HashManager;

/**
 * The hash manager of this app, which also accepts the scrypt hashes of the old app (ADR 0085): check() verifies them
 * with LegacyPassword and needsRehash() says yes, so the first sign-in replaces them with a hash of this app. New
 * hashes are always made by the configured driver. Registered with `extend('hash')` in AppServiceProvider.
 */
final class LegacyAwareHashManager extends HashManager
{
    /**
     * @param  string  $value
     * @param  string  $hashedValue
     * @param  array<string, mixed>  $options
     */
    public function check(#[\SensitiveParameter] $value, $hashedValue, array $options = []): bool
    {
        if (LegacyPassword::isLegacy($hashedValue)) {
            return LegacyPassword::check($value, $hashedValue);
        }

        return parent::check($value, $hashedValue, $options);
    }

    /**
     * @param  string  $hashedValue
     * @param  array<string, mixed>  $options
     */
    public function needsRehash($hashedValue, array $options = []): bool
    {
        return LegacyPassword::isLegacy($hashedValue) || parent::needsRehash($hashedValue, $options);
    }
}
