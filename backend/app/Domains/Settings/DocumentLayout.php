<?php

namespace App\Domains\Settings;

/**
 * Layout of the PDF documents (Beheer > Documentopmaak): logo, header style, colours, font, footer and company block,
 * one per kind of sale (ADR 0175): Handel in the setting `documentLayout`, Installatie in `documentLayoutInstallation`.
 * Until Installatie is saved for the first time it is a copy of Handel under its own name. A document without a kind
 * (purchase order, count sheet) takes the layout of Handel with the general company details.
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

    public const string TRADE = 'handel';

    public const string INSTALLATION = 'installatie';

    public const array KINDS = [self::TRADE, self::INSTALLATION];

    /** The name of the company block until it is saved for the first time. */
    public const array NAMES = [self::TRADE => 'Aquatech Nederland', self::INSTALLATION => 'AquaTechService'];

    /** The company block: field => [maximum length, field of the company details it replaces]. Empty = the general company details. */
    public const array COMPANY_FIELDS = [
        'companyName' => [200, 'name'], 'companyWebsite' => [200, 'website'], 'companyEmail' => [200, 'email'],
        'companyPhone' => [40, 'phone'], 'companyAddress' => [400, 'address'], 'companyIban' => [40, 'iban'],
    ];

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
        'companyName' => '',
        'companyWebsite' => '',
        'companyEmail' => '',
        'companyPhone' => '',
        'companyAddress' => '',
        'companyIban' => '',
    ];

    public function __construct(private readonly Settings $settings) {}

    /**
     * The stored layout completed with the defaults; unknown fields are left out.
     *
     * @return array<string, bool|int|string>
     */
    public function get(?string $kind = null): array
    {
        $stored = $this->settings->array('documentLayout');
        if ($kind === self::INSTALLATION) {
            $own = $this->settings->array('documentLayoutInstallation');
            // The company block is never copied: the documents of Installatie would carry the name of Handel.
            $stored = $own !== [] ? $own : array_diff_key($stored, self::COMPANY_FIELDS);
        }
        $layout = [];
        foreach (self::defaults($kind) as $field => $default) {
            $value = $stored[$field] ?? null;
            $layout[$field] = get_debug_type($value) === get_debug_type($default) && (is_bool($value) || is_int($value) || is_string($value)) ? $value : $default;
        }

        return $layout;
    }

    /**
     * The standard layout of a kind: the same look, each with its own name.
     *
     * @return array<string, bool|int|string>
     */
    public static function defaults(?string $kind = null): array
    {
        return [...self::DEFAULTS, 'companyName' => self::NAMES[$kind ?? self::TRADE] ?? ''];
    }

    /**
     * The company details that a kind of sale has of its own, under the names of the general ones; without a kind none.
     *
     * @return array<string, string>
     */
    public function company(?string $kind): array
    {
        return $kind === null ? [] : self::companyOf($this->get($kind));
    }

    /**
     * The filled fields of the company block of a layout, under the names of the general company details.
     *
     * @param  array<string, bool|int|string>  $layout
     * @return array<string, string>
     */
    public static function companyOf(array $layout): array
    {
        $own = [];
        foreach (self::COMPANY_FIELDS as $field => [, $name]) {
            $value = trim((string) $layout[$field]);
            if ($value !== '') {
                $own[$name] = $value;
            }
        }

        return $own;
    }

    /**
     * Stores a layout that was validated before.
     *
     * @param  array<string, bool|int|string>  $layout
     */
    public function save(array $layout, string $kind = self::TRADE): void
    {
        $this->settings->set($kind === self::INSTALLATION ? 'documentLayoutInstallation' : 'documentLayout', array_intersect_key($layout, self::DEFAULTS));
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
