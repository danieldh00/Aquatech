<?php

namespace App\Domains\Mail;

/**
 * The public address of the logo in the mails. The logo is not embedded as a base64 image (a spam signal) but
 * fetched from the app itself: `/api/mail-logo/{hash}.png`. The hash is of the image bytes, so a changed logo gets
 * a new address and mail clients never show an old one. The address is built from APP_URL, never from a request.
 */
final class MailLogo
{
    public static function url(string $hash): string
    {
        return rtrim(config()->string('app.url'), '/').self::path($hash);
    }

    /** The address on the app itself, for a page of the app. */
    public static function path(string $hash): string
    {
        return '/api/mail-logo/'.$hash.'.png';
    }
}
