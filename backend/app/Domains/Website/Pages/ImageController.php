<?php

namespace App\Domains\Website\Pages;

use App\Domains\Website\Models\SiteFile;
use Illuminate\Http\Response;

/** Images uploaded for the website, for every visitor. The web server asks for them here when it does not have the file. */
final class ImageController
{
    public function __invoke(string $file): Response
    {
        $image = SiteFile::query()->where('path', "images/{$file}")->first(['id', 'mime', 'data']) ?? abort(404);

        // The name has the time of the upload in it, so the file behind it never changes.
        return response((string) base64_decode($image->data, true), 200, [
            'Content-Type' => $image->mime,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
