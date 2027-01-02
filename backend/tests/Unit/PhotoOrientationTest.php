<?php

namespace Tests\Unit;

use App\Domains\Stock\Files\StockFileCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A phone photo stays upright, while place and camera are removed (Melding: TAK-0677). */
final class PhotoOrientationTest extends TestCase
{
    private const string PICTURE = "\xFF\xC0\x00\x0B\x08\x00\x10\x00\x20\x01\x01\x11\x00\xFF\xDA\x00\x08\x01\x01\x00\x00\x3F\x00\x00\xFF\xD9";

    private static function photo(string $exif): string
    {
        return "\xFF\xD8".($exif === '' ? '' : "\xFF\xE1".pack('n', strlen($exif) + 2).$exif).self::PICTURE;
    }

    /** One directory with the camera and the orientation, in either byte order. */
    private static function exif(int $orientation, bool $big): string
    {
        [$short, $long] = $big ? ['n', 'N'] : ['v', 'V'];

        return "Exif\x00\x00".($big ? "MM\x00\x2A" : "II\x2A\x00").pack($long.$short, 8, 2)
            .pack($short.$short.$long, 0x010F, 2, 4)."CAM\x00"
            .pack($short.$short.$long.$short.$short, 0x0112, 3, 1, $orientation, 0).pack($long, 0);
    }

    /** @return array<string, array{bool}> */
    public static function byteOrders(): array
    {
        return ['big-endian' => [true], 'little-endian' => [false]];
    }

    #[DataProvider('byteOrders')]
    public function test_the_way_up_is_kept_and_the_camera_is_removed(bool $big): void
    {
        $stored = StockFileCheck::check(self::photo(self::exif(6, $big)))['bytes'];

        $this->assertStringNotContainsString('CAM', $stored);
        $this->assertSame(1, substr_count($stored, 'Exif'));
        $this->assertStringContainsString(pack('nnNn', 0x0112, 3, 1, 6), $stored);
        $this->assertStringEndsWith(self::PICTURE, $stored);
        $this->assertSame([32, 16], array_slice((array) getimagesizefromstring($stored), 0, 2));
        // Storing what was downloaded again gives the same file, so it is recognised as a double.
        $this->assertSame($stored, StockFileCheck::check($stored)['bytes']);
    }

    /** @return array<string, array{string}> */
    public static function withoutOrientation(): array
    {
        return [
            'no exif' => [''],
            'upright' => [self::exif(1, true)],
            'unknown value' => [self::exif(99, true)],
            'directory outside the block' => ["Exif\x00\x00MM\x00\x2A\xFF\xFF\xFF\xFF"],
            'more entries than bytes' => ["Exif\x00\x00II\x2A\x00\x08\x00\x00\x00\xFF\xFF"],
            'empty block' => ["Exif\x00\x00"],
        ];
    }

    #[DataProvider('withoutOrientation')]
    public function test_anything_else_gets_no_exif_at_all(string $exif): void
    {
        $this->assertSame(self::photo(''), StockFileCheck::check(self::photo($exif))['bytes']);
    }
}
