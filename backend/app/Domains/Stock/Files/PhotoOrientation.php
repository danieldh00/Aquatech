<?php

namespace App\Domains\Stock\Files;

/**
 * Keeps a phone photo upright (Melding: TAK-0677). Phones store a portrait photo on its side with the EXIF tag Orientation;
 * removing all EXIF data loses that too. This puts back only that tag, in a block of its own, so place and camera stay gone.
 */
final class PhotoOrientation
{
    private const int TAG = 0x0112;

    /** The cleaned JPEG with the orientation of the original; unchanged when the original is upright or says nothing valid. */
    public static function keep(string $original, string $cleaned): string
    {
        $orientation = self::of($original);
        if ($orientation < 2 || $orientation > 8) {
            return $cleaned;
        }
        // Big-endian TIFF with one entry: tag, type SHORT, count 1, the value, and no next directory.
        $tiff = "MM\x00\x2A".pack('Nn', 8, 1).pack('nnNnn', self::TAG, 3, 1, $orientation, 0).pack('N', 0);
        $block = "Exif\x00\x00".$tiff;

        return "\xFF\xD8\xFF\xE1".pack('n', strlen($block) + 2).$block.substr($cleaned, 2);
    }

    /** The value of the tag in the first EXIF block, or 0. Every offset comes from the file, so each read is bounded. */
    private static function of(string $jpeg): int
    {
        $position = 2;
        while (substr($jpeg, $position, 1) === "\xFF") {
            $marker = ord(substr($jpeg, $position + 1, 1) ?: "\xDA");
            if ($marker === 0xFF) {
                $position++;

                continue;
            }
            $size = self::number(substr($jpeg, $position + 2, 2), true);
            if ($marker === 0xDA || $size < 2) {
                return 0;
            }
            if ($marker === 0xE1 && substr($jpeg, $position + 4, 6) === "Exif\x00\x00") {
                return self::inTiff(substr($jpeg, $position + 10, $size - 8));
            }
            $position += 2 + $size;
        }

        return 0;
    }

    private static function inTiff(string $tiff): int
    {
        $big = str_starts_with($tiff, 'MM');
        $directory = self::number(substr($tiff, 4, 4), $big);
        $count = self::number(substr($tiff, $directory, 2), $big);
        for ($index = 0; $index < $count; $index++) {
            $entry = substr($tiff, $directory + 2 + $index * 12, 12);
            if (strlen($entry) < 12) {
                return 0;
            }
            if (self::number(substr($entry, 0, 2), $big) === self::TAG) {
                return self::number(substr($entry, 8, 2), $big);
            }
        }

        return 0;
    }

    /** An unsigned number of two or four bytes; 0 when the bytes are not there. */
    private static function number(string $bytes, bool $big): int
    {
        return (int) hexdec(bin2hex($big ? $bytes : strrev($bytes)));
    }
}
