<?php

namespace App\Domains\Settings;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Reads and writes the settings of the organisation. A setting without a stored value has the default from
 * SettingsRegistry. Secrets are encrypted with the app key and only leave this class in full through `string()`,
 * for the server's own use; `view()` never contains them.
 */
final class Settings
{
    /** @var array<string, mixed>|null stored values (secrets still encrypted), loaded once per instance */
    private ?array $stored = null;

    /** The value as the app uses it: stored, else the default. A secret comes back decrypted. */
    public function get(string $key): mixed
    {
        $definition = SettingsRegistry::definition($key);
        $stored = $this->stored();
        if (! array_key_exists($key, $stored)) {
            return $definition->default;
        }
        if ($definition->type === SettingType::Secret) {
            return $this->decrypt($stored[$key]);
        }

        return $stored[$key];
    }

    public function bool(string $key): bool
    {
        return $this->get($key) === true;
    }

    public function int(string $key): int
    {
        $value = $this->get($key);
        $default = SettingsRegistry::definition($key)->default;

        return is_int($value) ? $value : (is_int($default) ? $default : 0);
    }

    public function string(string $key): string
    {
        $value = $this->get($key);

        return is_string($value) ? $value : '';
    }

    /**
     * @return array<array-key, mixed>
     */
    public function array(string $key): array
    {
        $value = $this->get($key);

        return is_array($value) ? $value : [];
    }

    /** Whether the setting has its own stored value (for a secret: whether a secret is set). */
    public function isStored(string $key): bool
    {
        SettingsRegistry::definition($key);

        return array_key_exists($key, $this->stored());
    }

    /**
     * Stores a value that was already validated against its definition. An address is normalised; an empty secret
     * or address removes the stored value, so the default applies again.
     */
    public function set(string $key, mixed $value): void
    {
        $definition = SettingsRegistry::definition($key);
        if ($definition->type === SettingType::Url && is_string($value)) {
            $value = PublicUrl::normalise($value) ?? '';
        }
        if (in_array($definition->type, [SettingType::Secret, SettingType::Url, SettingType::Text], true) && is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                $this->forget($key);

                return;
            }
        }
        $stored = $definition->type === SettingType::Secret && is_string($value) ? ['enc' => Crypt::encryptString($value)] : $value;

        Setting::query()->updateOrCreate(['key' => $key], ['value' => $stored]);
        $all = $this->stored();
        $all[$key] = $stored;
        $this->stored = $all;
    }

    /** Removes the stored value: the default applies again. */
    public function forget(string $key): void
    {
        SettingsRegistry::definition($key);
        Setting::query()->where('key', $key)->delete();
        $all = $this->stored();
        unset($all[$key]);
        $this->stored = $all;
    }

    /**
     * Beheer > Instellingen: per general setting its type, value and limits. A secret only says whether it is set
     * and, where the definition allows a hint, its last 4 characters.
     *
     * @return array<string, array{type: string, value: bool|int|string|null, default: bool|int|string|null, set: bool, hint: string|null, min: int|null, max: int|null, options: list<array{value: string, label: string}>}>
     */
    public function view(): array
    {
        $view = [];
        foreach (SettingsRegistry::general() as $key => $definition) {
            $secret = $definition->type === SettingType::Secret;
            $value = $this->get($key);
            $hint = null;
            if ($secret && $definition->hint && is_string($value) && mb_strlen($value) >= 12) {
                $hint = '…'.mb_substr($value, -4);
            }
            $view[$key] = [
                'type' => $definition->type->value,
                'value' => $secret ? null : self::scalar($value),
                'default' => $secret ? null : self::scalar($definition->default),
                'set' => $this->isStored($key),
                'hint' => $hint,
                'min' => $definition->min,
                'max' => $definition->max,
                'options' => array_map(
                    static fn (string $value, string $label): array => ['value' => $value, 'label' => $label],
                    array_keys($definition->options),
                    array_values($definition->options),
                ),
            ];
        }

        return $view;
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        if ($this->stored !== null) {
            return $this->stored;
        }
        $stored = [];
        foreach (Setting::query()->get(['key', 'value']) as $row) {
            if (SettingsRegistry::has($row->key)) {
                $stored[$row->key] = $row->value;
            }
        }

        return $this->stored = $stored;
    }

    /** An unreadable secret (other app key) counts as not set, never as an error for the whole request. */
    private function decrypt(mixed $stored): string
    {
        if (! is_array($stored) || ! is_string($stored['enc'] ?? null)) {
            return '';
        }
        try {
            return Crypt::decryptString($stored['enc']);
        } catch (DecryptException) {
            return '';
        }
    }

    private static function scalar(mixed $value): bool|int|string|null
    {
        return is_bool($value) || is_int($value) || is_string($value) ? $value : null;
    }
}
