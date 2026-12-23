<?php

namespace App\Domains\Mail\Http;

use App\Domains\Mail\MailLayout;
use App\Domains\Settings\Settings;
use Illuminate\Http\Response;

/**
 * Public: the logo of the mails as a PNG, so a mail can link to it instead of embedding it. Only the current logos
 * (of Handel and Installatie, of the mails and the documents) are served, the hash in the address must match; the logo is not secret, it is in every mail.
 */
final class ShowMailLogoController
{
    public function __invoke(string $hash, Settings $settings): Response
    {
        $dataUrl = (new MailLayout($settings))->logoByHash($hash);
        abort_if($dataUrl === null, 404);
        $bytes = (string) base64_decode(substr($dataUrl, strpos($dataUrl, ',') + 1), true);

        return new Response($bytes, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
