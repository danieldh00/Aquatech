<?php

namespace App\Domains\Webshop\Storefront\Models;

/**
 * Addresses of the images from Beheer on the shop pages (Melding: TAK-0183): a port of imageSrc and imageParts in
 * hub/backend/src/webshop/storefront-pages.js. A reference is 'asset:<file>' (a default file of the shop) or
 * 'media:<id>' (an image uploaded in Beheer). The page adds its relative root, so the addresses here are root-less.
 */
final class ShopImages
{
    /**
     * The default files that have a WebP version, with the widths of the small and the large WebP when a small one
     * exists too (IMAGE_WIDTHS and the files in the assets folder of the shop; ShopImagesTest checks the folder).
     */
    public const array WEBP = [
        'banner-druppelslang' => [600, 1000],
        'banner-pomp' => [600, 1000],
        'hero-tuin' => [720, 1440],
        'zakelijk-achtergrond' => [],
    ];

    /**
     * The address of an image (imageSrc).
     *
     * @param  string  $root  The relative root before the address.
     * @param  mixed  $reference  'asset:<file>' or 'media:<id>'.
     * @param  string  $version  The shop version (?v= of a default file).
     * @return string The address, or an empty text without image.
     */
    public static function src(string $root, mixed $reference, string $version): string
    {
        [$kind, $name] = self::split($reference);
        if ($kind === 'asset' && $name !== '') {
            return $root.'assets/'.$name.'?v='.$version;
        }

        return $kind === 'media' && $name !== '' ? $root.'media/'.JsValue::escape($name) : '';
    }

    /** The root-less address of an image (imagePathOf in the Vue models). */
    public static function path(mixed $reference, string $version): string
    {
        return self::src('', $reference, $version);
    }

    /**
     * The image with its WebP sources, root-less (imageParts).
     *
     * @return array{src: string, webp: array{sources: list<array{src: string, width: int}>, withSizes: bool}|null}|null
     */
    public static function picture(mixed $reference, string $version): ?array
    {
        $source = self::src('', $reference, $version);
        if ($source === '') {
            return null;
        }
        [$kind, $name] = self::split($reference);
        $stem = $kind === 'asset' && preg_match('/^([a-z0-9-]+)\.(?:jpg|png)$/i', $name, $match) === 1 ? $match[1] : null;
        if ($stem === null || ! array_key_exists($stem, self::WEBP)) {
            return ['src' => $source, 'webp' => null];
        }
        $large = 'assets/'.$stem.'.webp?v='.$version;
        $widths = self::WEBP[$stem];
        if (count($widths) === 2) {
            return ['src' => $source, 'webp' => ['sources' => [['src' => 'assets/'.$stem.'-klein.webp?v='.$version, 'width' => $widths[0]], ['src' => $large, 'width' => $widths[1]]], 'withSizes' => true]];
        }

        return ['src' => $source, 'webp' => ['sources' => [['src' => $large, 'width' => 0]], 'withSizes' => false]];
    }

    /**
     * The kind and the name of a reference (String(reference || '').split(':')).
     *
     * @return array{0: string, 1: string}
     */
    private static function split(mixed $reference): array
    {
        $pieces = explode(':', JsValue::text($reference));

        return [$pieces[0], $pieces[1] ?? ''];
    }
}
