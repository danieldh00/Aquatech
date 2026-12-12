<?php

namespace App\Domains\Articles\Media;

/**
 * Checks a picture on its content and removes the metadata (EXIF with place and camera, XMP, IPTC, text chunks).
 * JPEG, PNG and WebP only; the bytes of the picture itself are never touched, so no image library is needed.
 */
final class ImageCleaner
{
    public const int MAX_BYTES = 3_000_000;

    public const int MAX_SIDE = 4000;

    private const array PNG_KEEP = ['IHDR', 'PLTE', 'IDAT', 'IEND', 'tRNS', 'gAMA', 'cHRM', 'sRGB', 'iCCP', 'sBIT', 'bKGD', 'pHYs', 'acTL', 'fcTL', 'fdAT'];

    /**
     * The cleaned picture, or null when it is not a valid JPEG, PNG or WebP within the limits (the defaults, or
     * the roomier ones of a caller that stores drawings).
     *
     * @return array{bytes: string, mime: string, width: int, height: int}|null
     */
    public static function clean(string $bytes, int $maxBytes = self::MAX_BYTES, int $maxSide = self::MAX_SIDE): ?array
    {
        if ($bytes === '' || strlen($bytes) > $maxBytes) {
            return null;
        }
        $info = @getimagesizefromstring($bytes);
        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] > $maxSide || $info[1] > $maxSide) {
            return null;
        }
        $cleaned = match ($info[2]) {
            IMAGETYPE_JPEG => self::cleanJpeg($bytes),
            IMAGETYPE_PNG => self::cleanPng($bytes),
            IMAGETYPE_WEBP => self::cleanWebp($bytes),
            default => null,
        };
        if ($cleaned === null) {
            return null;
        }
        $mime = match ($info[2]) {
            IMAGETYPE_JPEG => 'image/jpeg',
            IMAGETYPE_PNG => 'image/png',
            default => 'image/webp',
        };

        return ['bytes' => $cleaned, 'mime' => $mime, 'width' => $info[0], 'height' => $info[1]];
    }

    /** JPEG without the APP1 (EXIF, XMP), APP13 (IPTC) and comment segments. */
    private static function cleanJpeg(string $bytes): ?string
    {
        if (! str_starts_with($bytes, "\xFF\xD8")) {
            return null;
        }
        $output = "\xFF\xD8";
        $position = 2;
        $length = strlen($bytes);
        while ($position + 4 <= $length) {
            if ($bytes[$position] !== "\xFF") {
                return null;
            }
            $marker = ord($bytes[$position + 1]);
            if ($marker === 0xFF) {
                $position++;

                continue;
            }
            if ($marker === 0xDA) {
                // Start of scan: the compressed picture follows to the end of the file.
                return $output.substr($bytes, $position);
            }
            if ($marker === 0xD9) {
                return $output."\xFF\xD9";
            }
            $segment = unpack('nlength', substr($bytes, $position + 2, 2));
            $segmentLength = is_int($segment['length'] ?? null) ? $segment['length'] : 0;
            if ($segmentLength < 2 || $position + 2 + $segmentLength > $length) {
                return null;
            }
            if (! in_array($marker, [0xE1, 0xED, 0xFE], true)) {
                $output .= substr($bytes, $position, 2 + $segmentLength);
            }
            $position += 2 + $segmentLength;
        }

        return null;
    }

    /** PNG without the chunks that carry text, time or EXIF. */
    private static function cleanPng(string $bytes): ?string
    {
        $signature = "\x89PNG\r\n\x1A\n";
        if (! str_starts_with($bytes, $signature)) {
            return null;
        }
        $output = $signature;
        $position = 8;
        $length = strlen($bytes);
        $ended = false;
        while ($position + 12 <= $length) {
            $header = unpack('Nsize/a4type', substr($bytes, $position, 8));
            $size = is_int($header['size'] ?? null) ? $header['size'] : 0;
            if ($header === false || $position + 12 + $size > $length) {
                return null;
            }
            if (in_array($header['type'], self::PNG_KEEP, true)) {
                $output .= substr($bytes, $position, 12 + $size);
            }
            $position += 12 + $size;
            if ($header['type'] === 'IEND') {
                $ended = true;
                break;
            }
        }

        return $ended ? $output : null;
    }

    /** WebP without the EXIF and XMP chunks; the extended header flags and the RIFF size are updated. */
    private static function cleanWebp(string $bytes): ?string
    {
        if (strlen($bytes) < 12 || ! str_starts_with($bytes, 'RIFF') || substr($bytes, 8, 4) !== 'WEBP') {
            return null;
        }
        $body = '';
        $position = 12;
        $length = strlen($bytes);
        while ($position + 8 <= $length) {
            $header = unpack('a4type/Vsize', substr($bytes, $position, 8));
            if ($header === false) {
                return null;
            }
            $size = is_int($header['size']) ? $header['size'] : 0;
            $padded = $size + ($size % 2);
            if ($position + 8 + $size > $length) {
                return null;
            }
            if (! in_array($header['type'], ['EXIF', 'XMP '], true)) {
                $chunk = substr($bytes, $position, 8 + $padded);
                if ($header['type'] === 'VP8X' && $size >= 1) {
                    // Flags byte: bit 3 = EXIF present, bit 2 = XMP present.
                    $chunk[8] = chr(ord($chunk[8]) & ~0x0C);
                }
                $body .= $chunk;
            }
            $position += 8 + $padded;
        }

        return 'RIFF'.pack('V', strlen($body) + 4).'WEBP'.$body;
    }
}
