<?php

namespace App\Domains\Articles;

/**
 * The notation of a size made of a diameter and a thread size (Melding: TAK-0141): "16 x 1/2", never "16 mm 1/2" or
 * `16 mm * 1/2 "`. Only a diameter followed by a thread size (with "mm", an x or * between them, or an inch sign) (a fraction such as 1/2 or 1 1/4, or a whole number with an
 * inch sign) is rewritten; a size of three diameters ("63 × 32 × 63 mm") and everything else stays as it is.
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
            // Without "mm", a separator or an inch sign it is a mixed number ("Motor 1 1/2 pk"), not a size.
            if (preg_match('/mm|[*xX×"”″]/u', $match[0]) !== 1) {
                return $match[0];
            }

            return $match[1].' x '.preg_replace('/\s+/', ' ', trim($match[2]));
        }, $text) ?? $text;
    }

    /**
     * The words that join separate Diameter and Draadmaat values into one label: "16 mm" + "1/2" becomes "16 x 1/2".
     * Null when the values are not a diameter and a thread size.
     *
     * @param array<string, string> $values Option name => value of a sub-article.
     */
    public static function label(array $values): ?string
    {
        $joined = self::normalize(implode(' ', $values));

        return $joined !== implode(' ', $values) ? $joined : null;
    }
}
