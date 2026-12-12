<?php

namespace App\Domains\Articles;

/**
 * Speaking article codes (ADR 0023): BRAND.KIND.DIAMETER.THREAD (UD.KBI.20.12) or without a brand KIND.DIAMETER.THREAD
 * (KBI.20.12). The thread is BSP in inches written as digits (1/2" = 12, 3/4" = 34, 1" = 1, 1 1/4" = 114); a metric
 * size is the number itself. Diameter and thread only live in the name and the code; the order of sub-articles
 * (small to large) is read from the code. Same rules as hub/frontend/shared/article-code.js.
 */
final class ArticleCode
{
    /** BSP sizes: code => [inches, label]. */
    public const array BSP_SIZES = [
        '18' => [0.125, '1/8"'],
        '14' => [0.25, '1/4"'],
        '38' => [0.375, '3/8"'],
        '12' => [0.5, '1/2"'],
        '34' => [0.75, '3/4"'],
        '1' => [1.0, '1"'],
        '114' => [1.25, '1 1/4"'],
        '112' => [1.5, '1 1/2"'],
        '2' => [2.0, '2"'],
        '212' => [2.5, '2 1/2"'],
        '3' => [3.0, '3"'],
        '4' => [4.0, '4"'],
    ];

    /** Code of a brand or kind: capitals and digits, starts with a capital, at most 8 characters. */
    public const string GROUP_CODE_PATTERN = '/^[A-Z][A-Z0-9]{0,7}$/';

    /** The kind part of a code; a second article group of the same kind gets a suffix (-2). */
    private const string KIND_PART_PATTERN = '/^[A-Z][A-Z0-9]{0,7}(-[0-9]{1,2})?$/';

    /** A free code (an article without a kind): letters, digits and . - _ / */
    public const string FREE_CODE_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9.\-_\/]{0,39}$/';

    private const array FRACTIONS = ['⅛' => ' 1/8', '¼' => ' 1/4', '⅜' => ' 3/8', '½' => ' 1/2', '¾' => ' 3/4'];

    public static function isGroupCode(string $value): bool
    {
        return preg_match(self::GROUP_CODE_PATTERN, $value) === 1;
    }

    /**
     * Reads a thread size as typed (3/4", ¾", 1 1/4 inch or the code in digits) and gives its code.
     *
     * @return array{code?: string, error?: string}
     */
    public static function threadCode(string $input): array
    {
        $text = trim($input);
        if ($text === '') {
            return ['code' => ''];
        }
        if (preg_match('/^[0-9]{1,3}$/', $text) === 1) {
            return ['code' => $text];
        }
        $text = strtr($text, self::FRACTIONS);
        $text = (string) preg_replace('/["”″]|inch|duim|bsp|\bg\b/i', '', $text);
        $text = trim((string) preg_replace('/\s+/', ' ', $text));
        $inches = null;
        if (preg_match('/^(?:([0-9]+)\s+)?([0-9]+)\/([0-9]+)$/', $text, $match) === 1 && (int) $match[3] > 0) {
            $inches = (int) ($match[1] === '' ? 0 : $match[1]) + (int) $match[2] / (int) $match[3];
        } elseif (preg_match('/^([0-9]+)$/', $text, $match) === 1) {
            $inches = (float) $match[1];
        }
        if ($inches === null) {
            return ['error' => 'De draadmaat "'.mb_substr(trim($input), 0, 20).'" is niet te lezen; schrijf bijvoorbeeld 3/4" of 1 1/4".'];
        }
        foreach (self::BSP_SIZES as $code => [$size]) {
            if (abs($size - $inches) < 0.0001) {
                return ['code' => (string) $code];
            }
        }

        return ['error' => 'De draadmaat '.$text.'" kent geen vaste code; kies een gangbare BSP-maat of tik de code in cijfers.'];
    }

    public static function threadLabel(string $code): string
    {
        return self::BSP_SIZES[$code][1] ?? $code;
    }

    private static function threadSortValue(string $code): float
    {
        return self::BSP_SIZES[$code][0] ?? (float) $code;
    }

    /**
     * Builds a code from its parts.
     *
     * @return array{code?: string, error?: string}
     */
    public static function build(string $brand, string $kind, string $diameter = '', string $thread = ''): array
    {
        if ($brand !== '' && ! self::isGroupCode($brand)) {
            return ['error' => 'De merkcode bestaat uit hoofdletters en cijfers en begint met een letter.'];
        }
        if (preg_match(self::KIND_PART_PATTERN, $kind) !== 1) {
            return ['error' => 'De soortcode bestaat uit hoofdletters en cijfers en begint met een letter.'];
        }
        $diameter = trim($diameter);
        if ($diameter !== '' && preg_match('/^[0-9]{1,4}$/', $diameter) !== 1) {
            return ['error' => 'De diameter is een heel getal in mm.'];
        }
        if ($thread !== '' && preg_match('/^[0-9]{1,3}$/', $thread) !== 1) {
            return ['error' => 'De draadmaat is een code in cijfers.'];
        }
        if ($thread !== '' && $diameter === '') {
            return ['error' => 'Een draadmaat hoort bij een diameter; vul de diameter in.'];
        }

        return ['code' => implode('.', array_filter([$brand, $kind, $diameter, $thread], static fn (string $part): bool => $part !== ''))];
    }

    /**
     * The parts of a speaking code, or null for a free code.
     *
     * @return array{brand: string, kind: string, diameter: string, thread: string}|null
     */
    public static function parse(string $code): ?array
    {
        $parts = explode('.', $code);
        if (count($parts) > 4 || in_array('', $parts, true)) {
            return null;
        }
        $letters = [];
        while ($parts !== [] && preg_match('/^[0-9]+$/', $parts[0]) !== 1) {
            $letters[] = array_shift($parts);
        }
        if ($letters === [] || count($letters) > 2 || count($parts) > 2) {
            return null;
        }
        foreach ($parts as $part) {
            if (preg_match('/^[0-9]{1,4}$/', $part) !== 1) {
                return null;
            }
        }
        $brand = count($letters) === 2 ? $letters[0] : '';
        $kind = count($letters) === 2 ? $letters[1] : $letters[0];
        if (($brand !== '' && ! self::isGroupCode($brand)) || preg_match(self::KIND_PART_PATTERN, $kind) !== 1) {
            return null;
        }

        return ['brand' => $brand, 'kind' => $kind, 'diameter' => $parts[0] ?? '', 'thread' => $parts[1] ?? ''];
    }

    /** Sort order of sub-articles: speaking codes small to large (diameter, then thread), free codes after them. */
    public static function compare(string $left, string $right): int
    {
        // Only a code with a diameter has a size; any other code (a free code or a bare kind) sorts after the sizes.
        $first = self::parse($left);
        $second = self::parse($right);
        $first = $first !== null && $first['diameter'] !== '' ? $first : null;
        $second = $second !== null && $second['diameter'] !== '' ? $second : null;
        if ($first !== null && $second !== null) {
            $byDiameter = (int) $first['diameter'] <=> (int) $second['diameter'];
            if ($byDiameter !== 0) {
                return $byDiameter;
            }
            $byThread = self::threadSortValue($first['thread']) <=> self::threadSortValue($second['thread']);
            if ($byThread !== 0) {
                return $byThread;
            }
        } elseif ($first !== null || $second !== null) {
            return $first !== null ? -1 : 1;
        }

        return strnatcasecmp($left, $right);
    }
}
