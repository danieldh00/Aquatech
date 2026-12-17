<?php

namespace App\Domains\Webshop\Storefront\Models;

use Collator;

/**
 * JavaScript value rules the shop page models need to give the same output as the old storefront (Melding: TAK-0183):
 * String(), trim(), split(/\s+/), JSON.stringify and localeCompare. Each one is written once here, so the models
 * themselves read as the old code.
 */
final class JsValue
{
    /** The characters JavaScript's \s and trim() count as white space. */
    public const string SPACE = '\s\x{00a0}\x{1680}\x{2000}-\x{200a}\x{2028}\x{2029}\x{202f}\x{205f}\x{3000}\x{feff}';

    private static ?Collator $collator = null;

    /** String(value): true/false, whole numbers without decimals, null as "null", a list joined with commas. */
    public static function string(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            $value === null => 'null',
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value) => (string) $value,
            is_float($value) => floor($value) === $value && abs($value) < 1e15 ? (string) (int) $value : (string) $value,
            is_array($value) => implode(',', array_map(self::string(...), $value)),
            default => '',
        };
    }

    /** String(value || ''): empty for anything falsy. */
    public static function text(mixed $value): string
    {
        return self::truthy($value) ? self::string($value) : '';
    }

    /** Truthiness as in JavaScript (an array or object is always true). */
    public static function truthy(mixed $value): bool
    {
        return ! ($value === null || $value === false || $value === '' || $value === 0 || $value === 0.0 || (is_float($value) && is_nan($value)));
    }

    /** String.prototype.trim. */
    public static function trim(string $text): string
    {
        return (string) preg_replace('/^['.self::SPACE.']+|['.self::SPACE.']+$/u', '', $text);
    }

    /**
     * text.split(/\s+/) after trim, without empty parts (also for an empty text).
     *
     * @return list<string>
     */
    public static function words(string $text): array
    {
        return array_values(array_filter((array) preg_split('/['.self::SPACE.']+/u', $text), static fn (mixed $part): bool => is_string($part) && $part !== ''));
    }

    /** Replaces every run of white space by one space (text.replace(/\s+/g, ' ')). */
    public static function squash(string $text): string
    {
        return (string) preg_replace('/['.self::SPACE.']+/u', ' ', $text);
    }

    /** text.slice(0, length) in characters. */
    public static function slice(string $text, int $length): string
    {
        return mb_substr($text, 0, $length);
    }

    /** String.prototype.toLowerCase. */
    public static function lower(string $text): string
    {
        return mb_strtolower($text);
    }

    /** a.localeCompare(b, 'nl'). */
    public static function compare(string $left, string $right): int
    {
        self::$collator ??= new Collator('nl_NL');
        $result = self::$collator->compare($left, $right);

        return $result === false ? 0 : $result;
    }

    /** A whole float as an int, so JSON shows 12 like JavaScript does and not 12.0. */
    public static function whole(mixed $value): mixed
    {
        if (is_float($value)) {
            return floor($value) === $value && abs($value) < 1e15 ? (int) $value : $value;
        }
        if (is_array($value)) {
            return array_map(self::whole(...), $value);
        }

        return $value;
    }

    /** JSON.stringify of a value (an empty PHP array is [], an object must be a stdClass). */
    public static function stringify(mixed $value): string
    {
        return (string) json_encode(self::whole($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** Math.round(value * 100) / 100 for a money amount; 0 for anything that is not a number (money in shop-analytics.js). */
    public static function money(mixed $value): int|float
    {
        $number = match (true) {
            is_int($value), is_float($value) => (float) $value,
            is_bool($value) => $value ? 1.0 : 0.0,
            $value === null => 0.0,
            is_string($value) && is_numeric(trim($value)) => (float) trim($value),
            is_string($value) && trim($value) === '' => 0.0,
            default => NAN,
        };
        if (! is_finite($number)) {
            return 0;
        }
        $rounded = floor($number * 100 + 0.5) / 100;

        return floor($rounded) === $rounded ? (int) $rounded : $rounded;
    }

    /** escapeHtml in storefront-pages.js. */
    public static function escape(mixed $value): string
    {
        return strtr($value === null ? '' : self::string($value), ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;', "'" => '&#39;']);
    }
}
