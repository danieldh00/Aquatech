<?php

namespace App\Domains\Settings;

/**
 * Type, default and limits of one setting. Built with the named constructors, one line per key in SettingsRegistry.
 */
final readonly class SettingDefinition
{
    /**
     * @param  bool|int|string|array<array-key, mixed>  $default
     * @param  array<string, string>  $options  value => label, only for a choice
     */
    private function __construct(
        public SettingType $type,
        public bool|int|string|array $default,
        public ?int $min = null,
        public ?int $max = null,
        public array $options = [],
        public bool $hint = false,
        public ?string $pattern = null,
    ) {}

    public static function bool(bool $default): self
    {
        return new self(SettingType::Bool, $default);
    }

    public static function int(int $default, int $min, int $max): self
    {
        return new self(SettingType::Int, $default, $min, $max);
    }

    /**
     * @param  array<string, string>  $options  value => label
     */
    public static function choice(string $default, array $options): self
    {
        return new self(SettingType::Choice, $default, options: $options);
    }

    /** A public https address (http only for localhost), stored with a trailing slash; empty = not set. */
    public static function url(): self
    {
        return new self(SettingType::Url, '', max: 200);
    }

    /**
     * A short plain text (for example an id of an external service) that must match the pattern; empty = not set.
     */
    public static function text(int $max, string $pattern): self
    {
        return new self(SettingType::Text, '', max: $max, pattern: $pattern);
    }

    /**
     * Stored encrypted and never returned in full: only whether it is set and, with `hint`, the last 4 characters.
     */
    public static function secret(int $min, int $max, bool $hint = false): self
    {
        return new self(SettingType::Secret, '', $min, $max, hint: $hint);
    }

    /**
     * A structured value with its own screen and API.
     *
     * @param  array<array-key, mixed>  $default
     */
    public static function internal(array $default = []): self
    {
        return new self(SettingType::Internal, $default);
    }
}
