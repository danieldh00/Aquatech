<?php

namespace App\Domains\Settings;

/**
 * Layout of the PDF documents (Beheer > Documentopmaak): logo, header style, colours, font and footer, one setting
 * `documentLayout` per organisation. Taken over from hub/backend/src/verkoop/document-layout.js; the PDF engine that
 * draws it comes in wave 3, so there is no preview yet.
 */
final class DocumentLayout
{
    public const int MAX_LOGO_BYTES = 300 * 1024;

    public const int MAX_LOGO_PIXELS = 2400;

    public const array LOGO_MODES = ['default', 'custom', 'none'];

    public const array LOGO_POSITIONS = ['left', 'right'];

    public const array HEADER_STYLES = ['band', 'plain'];

    public const array FONTS = ['sans', 'serif'];

    public const int FOOTER_MAX = 200;

    /** The layout the documents always had: the AquaTech logo in a coloured band. */
    public const array DEFAULTS = [
        'logoMode' => 'default',
        'logo' => '',
        'logoPosition' => 'left',
        'logoHeight' => 40,
        'headerStyle' => 'band',
        'headerColor' => '',
        'accentColor' => '',
        'font' => 'sans',
        'showCompanyInHeader' => true,
        'footerCompanyInfo' => true,
        'footerText' => '',
        'pageNumbers' => true,
    ];

    public function __construct(private readonly Settings $settings) {}

    /**
     * The stored layout completed with the defaults; unknown fields are left out.
     *
     * @return array<string, bool|int|string>
     */
    public function get(): array
    {
        $stored = $this->settings->array('documentLayout');
        $layout = [];
        foreach (self::DEFAULTS as $field => $default) {
            $value = $stored[$field] ?? null;
            $layout[$field] = get_debug_type($value) === get_debug_type($default) && (is_bool($value) || is_int($value) || is_string($value)) ? $value : $default;
        }

        return $layout;
    }

    /**
     * Stores a layout that was validated before.
     *
     * @param  array<string, bool|int|string>  $layout
     */
    public function save(array $layout): void
    {
        $this->settings->set('documentLayout', array_intersect_key($layout, self::DEFAULTS));
    }

    /**
     * Whether a data address holds a usable PNG logo: checked on the content (signature, header and size), not on
     * the name or the declared type.
     */
    public static function validLogo(string $dataUrl): bool
    {
        if (preg_match('#^data:image/png;base64,([A-Za-z0-9+/]+={0,2})$#', $dataUrl, $match) !== 1) {
            return false;
        }
        if (strlen($match[1]) > intdiv(self::MAX_LOGO_BYTES * 4, 3) + 4) {
            return false;
        }
        $bytes = base64_decode($match[1], true);
        if ($bytes === false || strlen($bytes) > self::MAX_LOGO_BYTES || strlen($bytes) < 33) {
            return false;
        }
        if (! str_starts_with($bytes, "\x89PNG\r\n\x1a\n") || substr($bytes, 12, 4) !== 'IHDR') {
            return false;
        }
        $size = unpack('Nwidth/Nheight', substr($bytes, 16, 8));
        if (! is_array($size) || ! is_int($size['width'] ?? null) || ! is_int($size['height'] ?? null)) {
            return false;
        }
        $width = $size['width'];
        $height = $size['height'];
        if ($width < 1 || $height < 1 || $width > self::MAX_LOGO_PIXELS || $height > self::MAX_LOGO_PIXELS) {
            return false;
        }
        $info = getimagesizefromstring($bytes);

        return $info !== false && $info[2] === IMAGETYPE_PNG && $info[0] === $width && $info[1] === $height;
    }
}
