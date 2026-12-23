<?php

namespace App\Domains\Planner;

/**
 * The background of a drawing (a photo or garden plan under the drawing) as the planner sends it:
 * `{dataUrl, width, height, paper, x, y, scale, opacity}`. The column `plans.background` holds it as JSON text; only
 * known keys and only an embedded image are kept, because the planner of another user shows it (Melding: TAK-0384).
 */
final class PlanBackground
{
    private const string IMAGE = '#^data:image/(?:png|jpe?g|webp|gif|bmp);base64,#';

    private const string BASE64 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/=';

    private const array NUMBERS = ['width', 'height', 'x', 'y', 'scale', 'opacity'];

    /** The text for the column, or null when this is no usable background. */
    public static function pack(mixed $background): ?string
    {
        if (! is_array($background) || ! is_string($background['dataUrl'] ?? null) || ! self::isImage($background['dataUrl'])) {
            return null;
        }
        $kept = ['dataUrl' => $background['dataUrl']];
        foreach (self::NUMBERS as $key) {
            $value = $background[$key] ?? null;
            if (is_int($value) || is_float($value)) {
                $kept[$key] = $value;
            }
        }
        // The paper size of a PDF: {widthM, ratio}.
        if (is_array($background['paper'] ?? null)) {
            $kept['paper'] = array_filter($background['paper'], fn (mixed $value): bool => is_int($value) || is_float($value));
        }

        return json_encode($kept, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * The background for the planner, or null when nothing usable is stored.
     *
     * @return array<string, mixed>|null
     */
    public static function unpack(?string $stored): ?array
    {
        $background = $stored === null ? null : json_decode($stored, true);

        /** @var array<string, mixed>|null */
        return is_array($background) && is_string($background['dataUrl'] ?? null) ? $background : null;
    }

    /** Counts the characters after the prefix instead of matching them: megabytes hit the limits of PCRE. */
    private static function isImage(string $dataUrl): bool
    {
        if (preg_match(self::IMAGE, $dataUrl, $prefix) !== 1) {
            return false;
        }
        $length = strlen($dataUrl) - strlen($prefix[0]);

        return $length > 0 && strspn($dataUrl, self::BASE64, strlen($prefix[0])) === $length;
    }
}
