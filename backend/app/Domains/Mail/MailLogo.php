<?php

namespace App\Domains\Mail;

/**
 * The public address of the logo in the mails. The logo is not embedded as a base64 image (a spam signal) but
 * fetched from the app itself: `/api/mail-logo/{hash}.png`. The hash is of the image bytes, so a changed logo gets
 * a new address and mail clients never show an old one. The address is built from APP_URL, never from a request.
 *
 * A mail from the mailbox of a website that this Hub shows takes the logo from that website instead (Melding: TAK-0696): a mail
 * that loads from another domain than its sender looks less trustworthy to a spam filter.
 */
final class MailLogo
{
    /** Of the logo on a website of this Hub (routes/website.php); the web server hands /storage/ on to Laravel. */
    private const string SITE_FOLDER = '/storage/mail-logo/';

    /** @param  string|null  $site  address of the website the mail comes from, with https and without a slash at the end; null: the app */
    public static function url(string $hash, ?string $site = null): string
    {
        return $site === null ? rtrim(config()->string('app.url'), '/').self::path($hash) : $site.self::SITE_FOLDER.$hash.'.png';
    }

    /** The address on the app itself, for a page of the app. */
    public static function path(string $hash): string
    {
        return '/api/mail-logo/'.$hash.'.png';
    }
}
