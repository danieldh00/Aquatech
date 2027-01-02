<?php

namespace App\Domains\Mail;

use App\Domains\Settings\Colors;
use App\Domains\Settings\DocumentLayout;
use App\Domains\Settings\Settings;
use App\Domains\Settings\Theme;
use App\Support\Pdf\PngImage;

/**
 * The look of the e-mails of the organisation (setting `mailLayout`, Beheer > Mail-opmaak, ADR 0113): logo, header,
 * colours and footer. Taken over from hub/backend/src/platform/mail-layout.js; the per-type texts of the old app are
 * not part of it (the mails of this app keep their own texts). Colours that are not set follow Documentopmaak and then
 * the theme, so a mail always matches the documents of the organisation.
 *
 * @phpstan-type Layout array{logoMode: string, logo: string, logoPosition: string, logoHeight: int, headerStyle: string, headerColor: string, buttonColor: string, accentColor: string, showCompanyInFooter: bool, footerText: string}
 * @phpstan-type Style array{headerStyle: string, headerColor: string, buttonColor: string, accentColor: string, logo: array{data_url: string, hash: string, width: int, height: int}|null, logoPosition: string, logoHeight: int, showCompanyInFooter: bool, footerText: string}
 */
final class MailLayout
{
    public const array LOGO_MODES = ['document', 'custom', 'none'];

    public const array LOGO_POSITIONS = ['left', 'center'];

    public const array HEADER_STYLES = ['band', 'plain'];

    public const int FOOTER_MAX = 300;

    /** Minimal contrast with the white text on the header (4.5) and on the button (3: large, bold text). */
    public const array MIN_CONTRAST = ['headerColor' => 4.5, 'buttonColor' => 3.0];

    /** The look the mails always had, with the logo of Documentopmaak. */
    public const array DEFAULTS = [
        'logoMode' => 'document', 'logo' => '', 'logoPosition' => 'left', 'logoHeight' => 40, 'headerStyle' => 'band',
        'headerColor' => '', 'buttonColor' => '', 'accentColor' => '', 'showCompanyInFooter' => true, 'footerText' => '',
    ];

    public function __construct(private readonly Settings $settings) {}

    /**
     * The stored layout completed with the defaults.
     *
     * @return Layout
     */
    public function get(): array
    {
        return self::clean($this->settings->array('mailLayout'));
    }

    /**
     * @param  array<array-key, mixed>  $layout  validated before (MailLayoutRequest)
     * @return Layout
     */
    public function save(array $layout): array
    {
        $clean = self::clean($layout);
        $this->settings->set('mailLayout', $clean);

        return $clean;
    }

    /**
     * Cleans a layout: unknown fields fall away and a wrong value becomes the default (also for the take-over of the
     * old setting, which has the same field names).
     *
     * @param  array<array-key, mixed>  $raw
     * @return Layout
     */
    public static function clean(array $raw): array
    {
        $logo = is_string($raw['logo'] ?? null) && DocumentLayout::validLogo($raw['logo']) ? $raw['logo'] : '';
        $mode = is_string($raw['logoMode'] ?? null) && in_array($raw['logoMode'], self::LOGO_MODES, true) ? $raw['logoMode'] : 'document';
        $height = is_numeric($raw['logoHeight'] ?? null) ? (int) round((float) $raw['logoHeight']) : 40;
        $choice = static fn (string $field, array $options, string $default): string => is_string($raw[$field] ?? null) && in_array($raw[$field], $options, true) ? $raw[$field] : $default;
        $color = static function (string $field) use ($raw): string {
            $hex = Colors::hex($raw[$field] ?? null) ?? '';
            $minimum = self::MIN_CONTRAST[$field] ?? 0.0;

            return $hex !== '' && $minimum > 0.0 && Colors::contrast($hex, Colors::WHITE) < $minimum ? '' : $hex;
        };
        $footer = is_string($raw['footerText'] ?? null) ? trim(str_replace("\r", '', $raw['footerText'])) : '';

        return [
            'logoMode' => $mode === 'custom' && $logo === '' ? 'document' : $mode,
            'logo' => $logo,
            'logoPosition' => $choice('logoPosition', self::LOGO_POSITIONS, 'left'),
            'logoHeight' => max(20, min(80, $height)),
            'headerStyle' => $choice('headerStyle', self::HEADER_STYLES, 'band'),
            'headerColor' => $color('headerColor'),
            'buttonColor' => $color('buttonColor'),
            'accentColor' => $color('accentColor'),
            'showCompanyInFooter' => ($raw['showCompanyInFooter'] ?? true) !== false,
            'footerText' => mb_substr($footer, 0, self::FOOTER_MAX),
        ];
    }

    /**
     * What a mail is drawn with: the colours that apply (own, else Documentopmaak, else the theme), the logo and the footer.
     *
     * @param  Layout|null  $draft  a layout that is not saved yet (for the preview); else the stored one
     * @param  string|null  $kind  handel or installatie: the logo and colours of the documents of that kind (ADR 0175)
     * @return Style
     */
    public function style(?array $draft = null, ?string $kind = null): array
    {
        $layout = $draft ?? $this->get();
        $document = (new DocumentLayout($this->settings))->get($kind);
        if ($kind === DocumentLayout::INSTALLATION && $this->settings->array('documentLayoutInstallation') !== []) {
            // Installatie has a look of its own: the logo and colours chosen for all mails step back for it.
            $layout['logoMode'] = $layout['logoMode'] === 'none' ? 'none' : 'document';
            $layout['headerColor'] = $document['headerColor'] !== '' ? '' : $layout['headerColor'];
            $layout['accentColor'] = $document['accentColor'] !== '' ? '' : $layout['accentColor'];
        }
        $theme = (new Theme($this->settings))->colors();
        $logo = $this->logo($layout, $document);

        return [
            'headerStyle' => $layout['headerStyle'],
            'headerColor' => $layout['headerColor'] !== '' ? $layout['headerColor'] : (Colors::hex($document['headerColor']) ?? $theme['navy']),
            'buttonColor' => $layout['buttonColor'] !== '' ? $layout['buttonColor'] : $theme['green'],
            'accentColor' => $layout['accentColor'] !== '' ? $layout['accentColor'] : (Colors::hex($document['accentColor']) ?? $theme['teal']),
            'logo' => $logo === null ? null : ['data_url' => $logo['data_url'], 'hash' => $logo['hash'], 'height' => $layout['logoHeight'], 'width' => (int) round($layout['logoHeight'] * $logo['ratio'])],
            'logoPosition' => $layout['logoPosition'],
            'logoHeight' => $layout['logoHeight'],
            'showCompanyInFooter' => $layout['showCompanyInFooter'],
            'footerText' => $layout['footerText'],
        ];
    }

    /**
     * The logo on the documents of a kind, for a page that shows such a document; `band` = it stands on a coloured band.
     *
     * @return array{data_url: string, hash: string, band: bool}|null
     */
    public function documentLogo(?string $kind): ?array
    {
        $document = (new DocumentLayout($this->settings))->get($kind);
        $band = $document['headerStyle'] === 'band';
        $logo = $this->logo([...self::DEFAULTS, 'headerStyle' => $band ? 'band' : 'plain'], $document);

        return $logo === null ? null : ['data_url' => $logo['data_url'], 'hash' => $logo['hash'], 'band' => $band];
    }

    /** The data address of a logo in use, by the hash in its public address; null for any other hash. */
    public function logoByHash(string $hash): ?string
    {
        foreach ([null, ...DocumentLayout::KINDS] as $kind) {
            foreach ([$this->style(null, $kind)['logo'], $this->documentLogo($kind)] as $logo) {
                if ($logo !== null && hash_equals($logo['hash'], $hash)) {
                    return $logo['data_url'];
                }
            }
        }

        return null;
    }

    /**
     * The logo: an own one, the one of Documentopmaak (the own logo there, else the white standard logo on a band),
     * or none. A plain header never gets the white logo (white on white): the company name stands there.
     *
     * @param  Layout  $layout
     * @param  array<string, bool|int|string>  $document
     * @return array{data_url: string, hash: string, ratio: float}|null
     */
    private function logo(array $layout, array $document): ?array
    {
        if ($layout['logoMode'] === 'none') {
            return null;
        }
        $dataUrl = '';
        if ($layout['logoMode'] === 'custom') {
            $dataUrl = $layout['logo'];
        } elseif ($document['logoMode'] === 'none') {
            return null;
        } elseif ($document['logoMode'] === 'custom' && is_string($document['logo']) && DocumentLayout::validLogo($document['logo'])) {
            $dataUrl = $document['logo'];
        }
        if ($dataUrl !== '') {
            $bytes = (string) base64_decode(substr($dataUrl, strlen('data:image/png;base64,')), true);
        } elseif ($layout['headerStyle'] === 'band') {
            $bytes = (string) file_get_contents(resource_path('pdf/logo-white.png'));
            $dataUrl = 'data:image/png;base64,'.base64_encode($bytes);
        } else {
            return null;
        }
        $size = PngImage::size($bytes);

        return $size === null ? null : ['data_url' => $dataUrl, 'hash' => substr(hash('sha256', $bytes), 0, 40), 'ratio' => $size['width'] / $size['height']];
    }
}
