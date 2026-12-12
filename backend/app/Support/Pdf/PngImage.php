<?php

namespace App\Support\Pdf;

/**
 * A PNG (8 bit RGB or RGBA, not interlaced) unpacked into deflated colour and alpha planes for PdfDocument.
 * Unpacking never grows beyond what the header promises, so a PNG bomb gives null.
 */
final class PngImage
{
    private const int MAX_PIXELS = 4_000_000;

    private function __construct(
        public readonly int $width,
        public readonly int $height,
        public readonly string $color,
        public readonly ?string $alpha,
    ) {}

    public static function parse(string $bytes): ?self
    {
        if (strlen($bytes) < 33 || substr($bytes, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            return null;
        }
        $position = 8;
        $width = $height = $depth = $type = $interlace = 0;
        $data = '';
        while ($position + 8 <= strlen($bytes)) {
            $header = unpack('Nlength', substr($bytes, $position, 4));
            $length = is_array($header) && is_int($header['length'] ?? null) ? $header['length'] : 0;
            $kind = substr($bytes, $position + 4, 4);
            $chunk = substr($bytes, $position + 8, $length);
            if ($kind === 'IHDR' && strlen($chunk) >= 13) {
                $fields = unpack('Nwidth/Nheight/Cdepth/Ctype/Ccompression/Cfilter/Cinterlace', $chunk);
                if (! is_array($fields)) {
                    return null;
                }
                $width = is_int($fields['width'] ?? null) ? $fields['width'] : 0;
                $height = is_int($fields['height'] ?? null) ? $fields['height'] : 0;
                $depth = is_int($fields['depth'] ?? null) ? $fields['depth'] : 0;
                $type = is_int($fields['type'] ?? null) ? $fields['type'] : 0;
                $interlace = is_int($fields['interlace'] ?? null) ? $fields['interlace'] : 0;
            } elseif ($kind === 'IDAT') {
                $data .= $chunk;
            } elseif ($kind === 'IEND') {
                break;
            }
            $position += 12 + $length;
        }
        if ($depth !== 8 || $interlace !== 0 || ($type !== 2 && $type !== 6) || $width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            return null;
        }
        $perPixel = $type === 6 ? 4 : 3;
        $stride = $width * $perPixel;
        $expected = ($stride + 1) * $height;
        $raw = @zlib_decode($data, $expected);
        if (! is_string($raw) || strlen($raw) < $expected) {
            return null;
        }

        $pixels = str_repeat("\0", $stride * $height);
        for ($y = 0; $y < $height; $y++) {
            $filter = ord($raw[$y * ($stride + 1)]);
            $source = $y * ($stride + 1) + 1;
            $row = $y * $stride;
            for ($x = 0; $x < $stride; $x++) {
                $left = $x >= $perPixel ? ord($pixels[$row + $x - $perPixel]) : 0;
                $up = $y > 0 ? ord($pixels[$row - $stride + $x]) : 0;
                $upLeft = $x >= $perPixel && $y > 0 ? ord($pixels[$row - $stride + $x - $perPixel]) : 0;
                $value = ord($raw[$source + $x]);
                $value += match ($filter) {
                    1 => $left,
                    2 => $up,
                    3 => ($left + $up) >> 1,
                    4 => self::paeth($left, $up, $upLeft),
                    default => 0,
                };
                $pixels[$row + $x] = chr($value & 255);
            }
        }

        $color = '';
        $alpha = $type === 6 ? '' : null;
        for ($i = 0, $count = $width * $height; $i < $count; $i++) {
            $color .= substr($pixels, $i * $perPixel, 3);
            if ($alpha !== null) {
                $alpha .= $pixels[$i * $perPixel + 3];
            }
        }

        return new self($width, $height, (string) gzcompress($color), $alpha === null ? null : (string) gzcompress($alpha));
    }

    private static function paeth(int $left, int $up, int $upLeft): int
    {
        $estimate = $left + $up - $upLeft;
        $toLeft = abs($estimate - $left);
        $toUp = abs($estimate - $up);
        $toUpLeft = abs($estimate - $upLeft);

        return $toLeft <= $toUp && $toLeft <= $toUpLeft ? $left : ($toUp <= $toUpLeft ? $up : $upLeft);
    }
}
