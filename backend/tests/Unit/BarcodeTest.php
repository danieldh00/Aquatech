<?php

namespace Tests\Unit;

use App\Domains\Articles\Labels\Barcode;
use PHPUnit\Framework\TestCase;

/**
 * The barcodes of the labels against known check digits and patterns.
 */
final class BarcodeTest extends TestCase
{
    public function test_ean_check_digits(): void
    {
        $this->assertSame(1, Barcode::checkDigit('400638133393'));
        $this->assertSame(4, Barcode::checkDigit('9638507'));
        $this->assertSame('4006381333931', Barcode::cleanEan('4006381333931'));
        $this->assertSame('4006381333931', Barcode::cleanEan('4006 3813-33931'));
        $this->assertSame('96385074', Barcode::cleanEan('96385074'));
        $this->assertNull(Barcode::cleanEan('4006381333932'));
        $this->assertNull(Barcode::cleanEan('12345'));
        $this->assertNull(Barcode::cleanEan(null));
        // A UPC-A becomes an EAN-13 with a leading 0.
        $this->assertSame('0036000291452', Barcode::cleanEan('036000291452'));
    }

    public function test_ean13_pattern(): void
    {
        $modules = Barcode::encodeEan('4006381333931');
        $this->assertSame(95, strlen($modules));
        $this->assertSame('101', substr($modules, 0, 3));
        // First digit 4: parity OEOOEE; second digit 0 (odd) is 0001101, third digit 0 (even) is the mirrored right set 0100111.
        $this->assertSame('0001101', substr($modules, 3, 7));
        $this->assertSame('0100111', substr($modules, 10, 7));
        $this->assertSame('01010', substr($modules, 45, 5));
        // Last digit 1 in the right set, then the end guard.
        $this->assertSame('1100110101', substr($modules, -10));
    }

    public function test_ean8_pattern(): void
    {
        $modules = Barcode::encodeEan('96385074');
        $this->assertSame(67, strlen($modules));
        $this->assertSame('101', substr($modules, 0, 3));
        $this->assertSame('01010', substr($modules, 31, 5));
        $this->assertSame('101', substr($modules, -3));
    }

    public function test_code128_values_and_check_digit(): void
    {
        // Example PJJ123C: start B, characters, check (104 + 48 + 84 + 126 + 68 + 90 + 114 + 245 = 879, mod 103 = 55), stop.
        $this->assertSame([104, 48, 42, 42, 17, 18, 19, 35, 55, 106], Barcode::code128Values('PJJ123C'));
        // Four or more digits go in set C: start C, pairs, check 47.
        $this->assertSame([105, 12, 34, 56, 78, 47, 106], Barcode::code128Values('12345678'));
        // Back from set C to set B for the letter: code B (100), A (33), check 102.
        $this->assertSame([105, 12, 34, 100, 33, 102, 106], Barcode::code128Values('1234A'));
        // Start, seven characters and check are 9 symbols of 11 modules, the stop symbol has 13.
        $this->assertSame(9 * 11 + 13, strlen(Barcode::encodeCode128('PJJ123C')));
    }

    public function test_the_choice_of_code(): void
    {
        $this->assertSame('ean13', Barcode::forArticle('4006381333931', 'ABC.1', 'ean')['type'] ?? null);
        $this->assertSame('code128', Barcode::forArticle('4006381333931', 'ABC.1', 'code128')['type'] ?? null);
        $this->assertSame('code128', Barcode::forArticle(null, 'ABC.1', 'code128')['type'] ?? null);
        $this->assertNull(Barcode::forArticle(null, 'ABC.1', 'ean'));
        $this->assertNull(Barcode::forArticle(null, 'Ünïcode', 'code128'));
        $this->assertNull(Barcode::forArticle(null, str_repeat('A', 41), 'code128'));
    }

    public function test_auto_is_a_qr_code_with_the_same_text_as_the_1d_code(): void
    {
        $withEan = Barcode::forArticle('4006381333931', 'ABC.1');
        $this->assertSame('qr', $withEan['type'] ?? null);
        $this->assertSame('4006381333931', $withEan['text'] ?? null);
        $this->assertSame('ABC.1', Barcode::forArticle(null, 'ABC.1')['text'] ?? null);
        // A QR code takes the longer codes a 1D code cannot, but not an empty or non-ASCII one.
        $this->assertSame('qr', Barcode::forArticle(null, str_repeat('A', 41))['type'] ?? null);
        $this->assertNull(Barcode::forArticle(null, str_repeat('A', 61)));
        $this->assertNull(Barcode::forArticle(null, 'Ünïcode'));
        $this->assertNull(Barcode::forArticle(null, '  '));
    }

    public function test_qr_matrix_is_square_with_finder_patterns(): void
    {
        $matrix = Barcode::qrMatrix('4006381333931');
        // 13 digits with error correction H fit version 1: 21 x 21 squares.
        $this->assertCount(21, $matrix);
        $this->assertCount(21, $matrix[0]);
        // The three finder patterns: a dark 7 x 7 ring in the corners (left top, right top, left bottom).
        $this->assertSame(array_fill(0, 7, true), array_slice($matrix[0], 0, 7));
        $this->assertSame(array_fill(0, 7, true), array_slice($matrix[0], 14, 7));
        $this->assertSame(array_fill(0, 7, true), array_slice($matrix[20], 0, 7));
        $this->assertFalse($matrix[1][1]);
        $this->assertTrue($matrix[2][2]);
    }

    public function test_bars_are_the_black_runs(): void
    {
        $this->assertSame([['start' => 1, 'width' => 2], ['start' => 5, 'width' => 1]], Barcode::bars('0110010'));
        $this->assertSame([['start' => 0, 'width' => 3]], Barcode::bars('111'));
    }
}
