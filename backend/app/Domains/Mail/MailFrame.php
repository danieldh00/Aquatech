<?php

namespace App\Domains\Mail;

use App\Domains\Settings\CompanyProfile;
use App\Domains\Settings\DocumentLayout;

/**
 * Puts the body of a mail in the house style of the organisation (ADR 0113): a header with the logo (or the company
 * name), the body, an optional button and a footer with the company details. E-mail safe HTML (tables and inline
 * styles), as the old app drew it (hub/backend/src/platform/mail-layout.js, `renderMail`). Every mail that leaves
 * through the transport `graph` is framed here, so a new mail needs nothing of its own; a body that already is a
 * whole document is left alone.
 *
 * @phpstan-import-type Style from MailLayout
 * @phpstan-import-type Layout from MailLayout
 */
final class MailFrame
{
    /** Tells the transport for which kind of sale a mail is (ForSalesKind). */
    public const string KIND_HEADER = 'X-Aquatech-Soort';

    public function __construct(private readonly MailLayout $layout, private readonly CompanyProfile $company, private readonly DocumentLayout $documents) {}

    /** Whether the body is already a whole HTML document (then it keeps its own look). */
    public static function isDocument(string $html): bool
    {
        return preg_match('/^\s*(<!doctype|<html)/i', $html) === 1;
    }

    /**
     * The mail in the stored layout; a body that is a whole document stays as it is.
     *
     * @param  MailSite|null  $site  the website the mail comes from, which also decides the kind
     */
    public function wrap(string $bodyHtml, ?string $kind = null, ?MailSite $site = null): string
    {
        return self::isDocument($bodyHtml) ? $bodyHtml : $this->render($bodyHtml, null, null, true, $site->kind ?? $kind, $site);
    }

    /**
     * The mail as a whole document.
     *
     * @param  string  $bodyHtml  HTML of the paragraphs (already safe)
     * @param  array{label: string, href: string}|null  $button
     * @param  Style|null  $style  a style that is not saved yet (for the preview)
     * @param  bool  $hostedLogo  point the logo at the public address of the app instead of embedding it: a mail with
     *                            an inline base64 image is scored as junk (the preview cannot, its logo is not saved)
     * @param  string|null  $kind  handel or installatie: in the look and with the company block of that kind (ADR 0175)
     * @param  MailSite|null  $site  the website the mail comes from: with its logo, name and address
     */
    public function render(string $bodyHtml, ?array $button = null, ?array $style = null, bool $hostedLogo = false, ?string $kind = null, ?MailSite $site = null): string
    {
        $look = $style ?? $this->layout->style(null, $kind);
        $company = $this->company->get($kind);
        if ($site !== null) {
            $company['website'] = $site->website;
        }
        if ($site?->name !== null) {
            // The general phone number and address are those of the other website: only what the kind has of its own.
            $own = $this->documents->company($kind);
            $company = [...$company, 'name' => $site->name, 'phone' => $own['phone'] ?? '', 'email' => $own['email'] ?? ''];
        }
        $band = $look['headerStyle'] === 'band' && $site?->logo === null;
        $align = $look['logoPosition'] === 'center' ? 'center' : 'left';
        $ink = $band ? '#ffffff' : $look['headerColor'];
        $name = self::e($company['name']);
        $logo = $look['logo'];
        $source = $logo === null ? '' : ($hostedLogo ? MailLogo::url($logo['hash'], $site?->origin) : $logo['data_url']);
        if ($site?->logo !== null) {
            $source = $site->logo['url'];
            $logo = ['height' => $look['logoHeight'], 'width' => (int) round($look['logoHeight'] * $site->logo['ratio'])];
        }
        $brand = $logo !== null
            ? '<img src="'.self::e($source).'" width="'.$logo['width'].'" height="'.$logo['height'].'" alt="'.$name.'" style="display:block;border:0;height:'.$logo['height'].'px;width:'.$logo['width'].'px;max-width:100%'.($align === 'center' ? ';margin:0 auto' : '').'">'
            : '<span style="font-size:18px;font-weight:700;color:'.$ink.'">'.$name.'</span>';
        $headerBackground = $band ? $look['headerColor'] : '#ffffff';
        $headerBorder = $band ? '' : 'border-bottom:3px solid '.$look['accentColor'].';';
        $buttonHtml = $button === null || preg_match('#^https?://#', $button['href']) !== 1 ? '' : '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:22px 0"><tr><td bgcolor="'.$look['buttonColor'].'" style="background:'.$look['buttonColor'].';border-radius:6px"><a href="'.self::e($button['href']).'" style="color:#ffffff;text-decoration:none;padding:12px 20px;font-weight:600;display:inline-block">'.self::e($button['label']).'</a></td></tr></table>';

        $sign = $look['showCompanyInFooter'] ? array_values(array_filter([$company['name'], $company['phone'], $company['email'], $company['website']], static fn (string $part): bool => $part !== '')) : [];
        $footerLines = array_values(array_filter([
            $sign === [] ? '' : self::e(implode(' · ', $sign)),
            $look['footerText'] === '' ? '' : nl2br(self::e($look['footerText']), false),
        ], static fn (string $line): bool => $line !== ''));
        $footer = $footerLines === []
            ? '<tr><td style="font-size:0;line-height:0;border-top:3px solid '.$look['accentColor'].'">&nbsp;</td></tr>'
            : '<tr><td style="padding:14px 24px;border-top:3px solid '.$look['accentColor'].';font-size:12px;line-height:1.5;color:#6b7785">'.implode('<br>', $footerLines).'</td></tr>';

        return '<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><title>'.$name.'</title></head>'."\n"
            .'<body style="margin:0;background:#f4f6f9;font-family:Montserrat,Arial,sans-serif;color:#1d2733">'."\n"
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f9"><tr><td align="center" style="padding:24px 12px">'."\n"
            .'<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:8px;overflow:hidden">'."\n"
            .'<tr><td align="'.$align.'" bgcolor="'.$headerBackground.'" style="background:'.$headerBackground.';padding:18px 24px;'.$headerBorder.'color:'.$ink.'">'.$brand.'</td></tr>'."\n"
            .'<tr><td style="padding:24px;font-size:15px;line-height:1.5">'."\n".$bodyHtml.$buttonHtml."\n".'</td></tr>'."\n"
            .$footer."\n"
            .'</table></td></tr></table></body></html>';
    }

    /**
     * The preview of the mail with the sample text, in a layout that is not saved yet.
     *
     * @param  Layout  $draft
     */
    public function preview(array $draft): string
    {
        $style = $this->layout->style($draft);
        $paragraphs = '';
        foreach (preg_split("/\n{2,}/", MailSample::TEXT) ?: [] as $paragraph) {
            $paragraphs .= '<p style="margin:0 0 14px">'.nl2br(self::e($paragraph), false).'</p>';
        }

        return $this->render($paragraphs, ['label' => MailSample::BUTTON, 'href' => rtrim(config()->string('app.url'), '/').'/offerte'], $style);
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
