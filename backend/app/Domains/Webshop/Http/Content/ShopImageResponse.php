<?php

namespace App\Domains\Webshop\Http\Content;

use Illuminate\Http\Response;

/**
 * The answer with a picture of the webshop content: its own type, never interpreted as a page (sandbox, nosniff).
 */
final class ShopImageResponse
{
    /**
     * @param  array{bytes: string, mime: string}  $file
     */
    public static function of(array $file, string $cacheControl): Response
    {
        return new Response($file['bytes'], 200, [
            'Content-Type' => $file['mime'],
            'Cache-Control' => $cacheControl,
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
