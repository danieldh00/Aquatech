<?php

namespace App\Domains\Website\Images;

use App\Domains\Website\WebsiteAddress;
use Dom\HTMLDocument;

/** The photos inside a text: which file one shows, and what its alt text is. */
final class TextPhotos
{
    /**
     * The photos in a text that are files of the website.
     *
     * @return list<array{path: string, alt: string}> Path inside /storage/
     */
    public static function in(string $html): array
    {
        $photos = [];
        foreach (self::read($html)?->querySelectorAll('img') ?? [] as $image) {
            $path = self::path($image->getAttribute('src') ?? '');
            if ($path !== null) {
                $photos[] = ['path' => $path, 'alt' => trim($image->getAttribute('alt') ?? '')];
            }
        }

        return $photos;
    }

    /** The text with this alt text at every place where it shows the photo; exactly the same text when it does not. */
    public static function describe(string $html, string $path, string $alt): string
    {
        return self::change($html, $path, 'alt', $alt);
    }

    /** The value of an image field or a text with another photo in place of this one; exactly the same when it does not show it. */
    public static function replace(string $value, string $from, string $to): string
    {
        return $value === $from ? $to : self::change($value, $from, 'src', "/storage/{$to}");
    }

    private static function change(string $html, string $path, string $attribute, string $value): string
    {
        $document = self::read($html);
        $changed = false;
        foreach ($document?->querySelectorAll('img') ?? [] as $image) {
            if (self::path($image->getAttribute('src') ?? '') === $path && $image->getAttribute($attribute) !== $value) {
                $image->setAttribute($attribute, $value);
                $changed = true;
            }
        }

        return $changed ? $document->body->innerHTML ?? $html : $html;
    }

    /** Path inside /storage/ of an address in a text; null when it is not an image of the website. */
    public static function path(string $address): ?string
    {
        $hosts = implode('|', array_map(static fn (mixed $host): string => preg_quote(is_string($host) ? $host : '', '~'), [...WebsiteAddress::hosts(), ...config()->array('website.real_hosts')]));

        $path = preg_match("~^(?:https?://(?:{$hosts})/|/|(?:\\.\\./)*)storage/(images/[^/?#]+)(?:[?#]|$)~i", trim($address), $found) === 1
            ? rawurldecode($found[1]) : null;

        // No file has such a name, and the database refuses it.
        return $path !== null && mb_check_encoding($path, 'UTF-8') ? $path : null;
    }

    /** Most texts have no photo, and reading HTML takes time. */
    private static function read(string $html): ?HTMLDocument
    {
        return stripos($html, '<img') === false ? null : HTMLDocument::createFromString("<!DOCTYPE html><body>{$html}</body>", LIBXML_NOERROR, 'UTF-8');
    }
}
