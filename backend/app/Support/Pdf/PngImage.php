<?php

namespace App\Support\Pdf;

/**
 * A PNG (8 bits, RGB or RGBA, not interlaced) turned into what a PDF image needs: the colours and, apart, the alpha
 * channel as a soft mask. Anything else gives null. Unpacking never goes beyond what the header promises, so a small
 * file that unpacks to gigabytes is refused.
 */
final class PngImage
{
    private const int MAX_PIXELS = 4_000_000;

    /**
     * @param  string  $color  zlib-compressed RGB bytes
     * @param  string|null  $alpha  zlib-compressed alpha bytes
     */
    private function __construct(
        public readonly int $width,
        public readonly int $height,
        public readonly string $color,
        public readonly ?string $alpha,
    ) {}

    /**
     * The width and height from the header, or null when this is not a PNG.
     *
     * @return array{width: int, height: int}|null
     */
    public static function size(string $png): ?array
    {
        if (strlen($png) < 33 || ! str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            return null;
        }
        /** @var array{w: int, h: int}|false $header */
        $header = unpack('Nw/Nh', substr($png, 16, 8));

        return $header === false || $header['w'] < 1 || $header['h'] < 1 ? null : ['width' => $header['w'], 'height' => $header['h']];
    }

    public static function parse(string $png): ?self
    {
        if (self::size($png) === null) {
            return null;
        }
        $position = 8;
        $width = $height = $depth = $type = $interlace = 0;
        $compressed = '';
        $length = strlen($png);
        while ($position + 8 <= $length) {
            /** @var array{n: int}|false $chunk */
            $chunk = unpack('Nn', substr($png, $position, 4));
            if ($chunk === false) {
                return null;
            }
            $kind = substr($png, $position + 4, 4);
            $data = substr($png, $position + 8, $chunk['n']);
            if ($kind === 'IHDR' && strlen($data) >= 13) {
                /** @var array{w: int, h: int, d: int, t: int, i: int} $fields */
                $fields = unpack('Nw/Nh/Cd/Ct/x2/Ci', $data);
                [$width, $height, $depth, $type, $interlace] = [$fields['w'], $fields['h'], $fields['d'], $fields['t'], $fields['i']];
            } elseif ($kind === 'IDAT') {
                $compressed .= $data;
            } elseif ($kind === 'IEND') {
                break;
            }
            $position += 12 + $chunk['n'];
        }
        if ($depth !== 8 || $interlace !== 0 || ($type !== 2 && $type !== 6) || $width * $height > self::MAX_PIXELS) {
            return null;
        }
        $bytesPerPixel = $type === 6 ? 4 : 3;
        $stride = $width * $bytesPerPixel;
        $raw = @gzuncompress($compressed, ($stride + 1) * $height);
        if ($raw === false || strlen($raw) < ($stride + 1) * $height) {
            return null;
        }
        $color = '';
        $alpha = '';
        $previous = array_fill(0, $stride, 0);
        for ($row = 0; $row < $height; $row++) {
            $filter = ord($raw[$row * ($stride + 1)]);
            /** @var list<int> $bytes */
            $bytes = array_values(unpack('C*', substr($raw, $row * ($stride + 1) + 1, $stride)) ?: []);
            $current = self::unfilter($filter, $bytes, $previous, $bytesPerPixel);
            for ($offset = 0; $offset < $stride; $offset += $bytesPerPixel) {
                $color .= pack('C3', $current[$offset], $current[$offset + 1], $current[$offset + 2]);
                if ($type === 6) {
                    $alpha .= pack('C', $current[$offset + 3]);
                }
            }
            $previous = $current;
        }

        return new self($width, $height, (string) gzcompress($color), $type === 6 ? (string) gzcompress($alpha) : null);
    }

    /**
     * Reverses the filter of one PNG row.
     *
     * @param  list<int>  $bytes
     * @param  list<int>  $previous  the row above (zeros for the first row)
     * @return list<int>
     */
    private static function unfilter(int $filter, array $bytes, array $previous, int $bytesPerPixel): array
    {
        $row = [];
        foreach ($bytes as $index => $byte) {
            $left = $index >= $bytesPerPixel ? $row[$index - $bytesPerPixel] : 0;
            $up = $previous[$index] ?? 0;
            $upLeft = $index >= $bytesPerPixel ? ($previous[$index - $bytesPerPixel] ?? 0) : 0;
            $row[] = ($byte + match ($filter) {
                1 => $left,
                2 => $up,
                3 => ($left + $up) >> 1,
                4 => self::paeth($left, $up, $upLeft),
                default => 0,
            }) & 255;
        }

        return $row;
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
