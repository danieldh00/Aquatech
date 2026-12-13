<?php

namespace App\Domains\Articles\Conversion;

use App\Domains\Articles\ArticleCode;
use Illuminate\Support\Str;

/**
 * Reads a kind, a diameter and a thread size out of an article name (ADR 0023, step 3). Pure functions, no database;
 * the same rules as the old conversion screen.
 */
final class CodeReading
{
    private const array FRACTIONS = ['⅛' => ' 1/8', '¼' => ' 1/4', '⅜' => ' 3/8', '½' => ' 1/2', '¾' => ' 3/4'];

    /** Lower case, plain fractions and quotes, one space between words, so reading does not trip on spelling. */
    public static function normalize(string $text): string
    {
        $text = strtr(Str::lower($text), self::FRACTIONS);
        $text = (string) preg_replace('/[”″]|\'\'/u', '"', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** Whether a word or phrase (lower case) stands in the text as a whole word. */
    public static function hasWord(string $text, string $phrase): bool
    {
        return $phrase !== '' && preg_match('/(^|[^a-z0-9])'.preg_quote($phrase, '/').'($|[^a-z0-9])/u', $text) === 1;
    }

    /** The diameter in mm: after ø or "diameter", or right before "mm". Empty when there is none. */
    public static function diameter(string $text): string
    {
        if (preg_match('/(?:ø|⌀|\bdia(?:m(?:eter)?)?\.?|\bd)\s*=?\s*(\d{1,4})(?:\s*mm)?(?![\d\/])/u', $text, $match) === 1
            || preg_match('/(\d{1,4})\s*mm\b/u', $text, $match) === 1) {
            return $match[1];
        }

        return '';
    }

    /** The thread size (BSP in inches) as a code in digits (34 for 3/4"), or empty when no known size is named. */
    public static function thread(string $text): string
    {
        $patterns = [
            '/(?:^|[^\d\/])(\d+\s+\d\/\d|\d\/\d)\s*(?:"|inch|duim|bsp|bsm)?/u',
            '/\b(?:bsp|rp|g|r)\s*(\d+\s+\d\/\d|\d\/\d|\d)\b/u',
            '/(?:^|[^\d\/.,])(\d)\s*(?:"|inch|duim)/u',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $match) !== 1) {
                continue;
            }
            $thread = ArticleCode::threadCode($match[1]);
            if (! isset($thread['error']) && ($thread['code'] ?? '') !== '') {
                return $thread['code'];
            }
        }

        return '';
    }

    /**
     * The kind (and with it the brand) for a text: the longest kind name or code that stands in it as a whole word; a
     * brand named in the text decides between kinds with the same code.
     *
     * @param  list<array{id: string, code: string, name: string, main_group_id: string|null}>  $kinds
     * @param  list<array{id: string, code: string, name: string}>  $brands
     * @return array{id: string, code: string, name: string, main_group_id: string|null}|null
     */
    public static function kind(string $text, array $kinds, array $brands): ?array
    {
        $bestScore = 0;
        $bestCode = '';
        foreach ($kinds as $kind) {
            $name = self::normalize($kind['name']);
            $score = max(self::hasWord($text, $name) ? mb_strlen($name) : 0, self::hasWord($text, Str::lower($kind['code'])) ? mb_strlen($kind['code']) : 0);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestCode = $kind['code'];
            }
        }
        if ($bestScore === 0) {
            return null;
        }
        $options = array_values(array_filter($kinds, static fn (array $kind): bool => $kind['code'] === $bestCode));
        $named = array_values(array_filter($brands, static fn (array $brand): bool => self::hasWord($text, self::normalize($brand['name'])) || self::hasWord($text, Str::lower($brand['code']))));
        usort($named, static fn (array $left, array $right): int => mb_strlen($right['name']) <=> mb_strlen($left['name']));
        $brand = $named[0] ?? null;
        foreach ($options as $kind) {
            if ($brand !== null && $kind['main_group_id'] === $brand['id']) {
                return $kind;
            }
        }
        foreach ($options as $kind) {
            if ($kind['main_group_id'] === null) {
                return $kind;
            }
        }

        return count($options) === 1 ? $options[0] : null;
    }
}
