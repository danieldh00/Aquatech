<?php

namespace App\Domains\Settings\Legacy;

use App\Domains\Settings\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The settings of the old app as they were at the take-over (internal setting `legacySettings`, ADR 0085). A domain
 * that is built later takes its starting values from here: `value('shopShipping')` gives the old value (decoded
 * JSON), `secret('captchaSecret')` the decrypted secret. Read-only; the take-over is the only writer.
 */
final class ParkedSettings
{
    public const string KEY = 'legacySettings';

    public function __construct(private readonly Settings $settings) {}

    /** The old value of a setting, or null when the old app had none stored. */
    public function value(string $oldKey): mixed
    {
        $values = $this->settings->array(self::KEY)['values'] ?? null;

        return is_array($values) ? ($values[$oldKey] ?? null) : null;
    }

    /** The old secret in plain text, or an empty string when there was none or it cannot be read. */
    public function secret(string $oldKey): string
    {
        $secrets = $this->settings->array(self::KEY)['secrets'] ?? null;
        $sealed = is_array($secrets) ? ($secrets[$oldKey] ?? null) : null;
        if (! is_string($sealed)) {
            return '';
        }
        try {
            return Crypt::decryptString($sealed);
        } catch (DecryptException) {
            return '';
        }
    }

    /** Whether the old app had this setting stored (as a value or as a secret). */
    public function has(string $oldKey): bool
    {
        $archive = $this->settings->array(self::KEY);
        foreach (['values', 'secrets'] as $part) {
            if (is_array($archive[$part] ?? null) && array_key_exists($oldKey, $archive[$part])) {
                return true;
            }
        }

        return false;
    }
}
