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

    private static ?Collator $numericCollator = null;

    /** String(value): true/false, whole numbers without decimals, null as "null", a list joined with commas. */
    public static function string(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            $value === null => 'null',
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value) => (string) $value,
            is_float($value) => self::numberString($value),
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

    /** text.length: the number of UTF-16 code units, as JavaScript counts a string. */
    public static function length(string $text): int
    {
        return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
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

    /** a.localeCompare(b, 'nl', { numeric: true }): numbers in the text by value. */
    public static function compareNumeric(string $left, string $right): int
    {
        if (self::$numericCollator === null) {
            self::$numericCollator = new Collator('nl_NL');
            self::$numericCollator->setAttribute(Collator::NUMERIC_COLLATION, Collator::ON);
        }
        $result = self::$numericCollator->compare($left, $right);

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

    /** String(number): the shortest digits that read back as the same number, with an exponent from 1e21 and below 1e-6. */
    public static function numberString(int|float $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_nan($value)) {
            return 'NaN';
        }
        if (is_infinite($value)) {
            return $value > 0 ? 'Infinity' : '-Infinity';
        }
        if ($value == 0) {
            return '0';
        }
        $sign = $value < 0 ? '-' : '';
        // PHP's own shortest form (serialize_precision -1), taken apart into digits and the place of the decimal point.
        $text = strtolower(var_export(abs($value), true));
        [$mantissa, $exponent] = str_contains($text, 'e') ? explode('e', $text) : [$text, '0'];
        [$whole, $fraction] = str_contains($mantissa, '.') ? explode('.', $mantissa) : [$mantissa, ''];
        $digits = ltrim($whole.$fraction, '0');
        $point = strlen($whole) + (int) $exponent - (strlen($whole.$fraction) - strlen(ltrim($whole.$fraction, '0')));
        $digits = rtrim($digits, '0');
        $count = strlen($digits);
        if ($point >= $count && $point <= 21) {
            return $sign.$digits.str_repeat('0', $point - $count);
        }
        if ($point > 0 && $point <= 21) {
            return $sign.substr($digits, 0, $point).'.'.substr($digits, $point);
        }
        if ($point > -6 && $point <= 0) {
            return $sign.'0.'.str_repeat('0', -$point).$digits;
        }
        $power = $point - 1;

        return $sign.$digits[0].($count > 1 ? '.'.substr($digits, 1) : '').'e'.($power < 0 ? '-' : '+').abs($power);
    }

    /** Number(text) of a string: white space around it ignored, decimals and exponents, 0x/0o/0b, Infinity; NaN otherwise. */
    public static function number(string $text): float
    {
        $clean = self::trim($text);
        if ($clean === '') {
            return 0.0;
        }
        if (preg_match('/^0([xob])([0-9a-f]+)$/i', $clean, $match) === 1) {
            $base = ['x' => 16, 'o' => 8, 'b' => 2][strtolower($match[1])];
            $allowed = ['x' => '/^[0-9a-f]+$/i', 'o' => '/^[0-7]+$/', 'b' => '/^[01]+$/'][strtolower($match[1])];

            return preg_match($allowed, $match[2]) === 1 ? (float) base_convert(strtolower($match[2]), $base, 10) : NAN;
        }
        if (preg_match('/^[+-]?Infinity$/', $clean) === 1) {
            return str_starts_with($clean, '-') ? -INF : INF;
        }
        if (preg_match('/^[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?$/i', $clean) === 1) {
            return (float) $clean;
        }

        return NAN;
    }

    /** Number.parseInt(String(value), 10): the leading whole number, NaN without one. */
    public static function parseInt(mixed $value): float
    {
        $text = self::trim(is_array($value) && ! array_is_list($value) ? '[object Object]' : self::string($value));

        return preg_match('/^[+-]?\d+/', $text, $match) === 1 ? (float) $match[0] : NAN;
    }

    /** encodeURIComponent: everything except letters, digits and - _ . ! ~ * ' ( ) percent-encoded as UTF-8. */
    public static function encode(string $text): string
    {
        return strtr(rawurlencode($text), ['%21' => '!', '%2A' => '*', '%27' => "'", '%28' => '(', '%29' => ')']);
    }

    /** Math.round: the nearest whole number, halves up. */
    public static function round(float $value): float
    {
        return floor($value + 0.5);
    }

    /** decodeURIComponent: %-escapes as UTF-8; null where JavaScript throws (a broken escape or bytes that are no UTF-8). */
    public static function decodeComponent(string $text): ?string
    {
        if (preg_match('/%(?![0-9a-f]{2})/i', $text) === 1) {
            return null;
        }
        $decoded = rawurldecode($text);

        return mb_check_encoding($decoded, 'UTF-8') ? $decoded : null;
    }
}
