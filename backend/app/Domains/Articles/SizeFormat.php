<?php

namespace App\Domains\Articles;

/**
 * The notation of a size made of a diameter and a thread size (Melding: TAK-0141): "16 x 1/2", never "16 mm 1/2" or
 * `16 mm * 1/2 "`. A diameter followed by a thread size is rewritten when it has "mm" or an x or * between them, or
 * when the thread is a whole number with an inch sign (25 1"). A thread is a fraction such as 1/2 or 1 1/4. A size of
 * three diameters ("63 × 32 × 63 mm"), a mixed number ("Pijp 1 1/2\"") and everything else stay as they are.
 */
final class SizeFormat
{
    private const string PATTERN = '/(?<![\d\/.,])(\d{1,3})(?:\s*mm)?\s*(?:[*xX×]\s*)?((?:\d+\s+)?\d+\/\d+|\d+(?=\s*["”″]))(?:\s*["”″])?(?![\d\/]|\s*(?:cm|mtr|m|l|kg|kw|bar|mm)\b)/u';

    /**
     * The text with every diameter + thread size written as "<diameter> x <thread>".
     */
    public static function normalize(string $text): string
    {
        return preg_replace_callback(self::PATTERN, static function (array $match): string {
            // Evidence of a size: "mm", a separator, or a whole-number thread with an inch sign (25 1"). Anything else,
            // such as "Motor 1 1/2 pk" or `Pijp 1 1/2"`, is a mixed number.
            if (preg_match('/mm|[*xX×]/u', $match[0]) !== 1 && preg_match('/^\d+$/', $match[2]) !== 1) {
                return $match[0];
            }

            return $match[1].' x '.preg_replace('/\s+/', ' ', trim($match[2]));
        }, $text) ?? $text;
    }

    /**
     * The words that join separate Diameter and Draadmaat values into one label: "16 mm" + "1/2" becomes "16 x 1/2".
     * Null when the values are not a diameter and a thread size.
     *
     * @param  array<string, string>  $values  Option name => value of a sub-article.
     */
    public static function label(array $values): ?string
    {
        $joined = self::normalize(implode(' ', $values));

        return $joined !== implode(' ', $values) ? $joined : null;
    }
}
