<?php

namespace Tests\Unit\Support;

use App\Support\Pdf\PdfDocument;
use App\Support\Pdf\PdfFont;
use PHPUnit\Framework\TestCase;
use Tests\Support\PdfText;

final class PdfDocumentTest extends TestCase
{
    public function test_document_has_pages_text_and_a_valid_cross_reference_table(): void
    {
        $pdf = new PdfDocument('Titel', 'Auteur');
        $pdf->addPage();
        $pdf->text('Hallo (wereld) é €', 42, 50, 12, true);
        $pdf->rect(10, 10, 100, 20, fill: '#e6f4ec', stroke: '#172f5e');
        $pdf->line(10, 40, 100, 40);
        $pdf->addPage();
        $pdf->text('Tweede', 42, 50);
        $file = $pdf->output();

        $this->assertStringStartsWith('%PDF-1.4', $file);
        $this->assertStringContainsString('/Count 2', $file);
        $this->assertStringEndsWith("%%EOF\n", $file);
        $this->assertSame("Hallo \\(wereld\\) \\351 \\200\nTweede", PdfText::of($file));
        if (preg_match('/startxref\n(\d+)/', $file, $match) !== 1) {
            $this->fail('startxref missing');
        }
        $this->assertStringStartsWith('xref', substr($file, (int) $match[1], 4));
        preg_match_all('/(\d{10}) 00000 n /', $file, $offsets);
        foreach ($offsets[1] as $index => $offset) {
            $this->assertStringStartsWith(($index + 1).' 0 obj', substr($file, (int) $offset, 12));
        }
    }

    public function test_page_can_be_revisited_for_the_footer(): void
    {
        $pdf = new PdfDocument;
        $pdf->addPage();
        $pdf->addPage();
        $pdf->setPage(0);
        $pdf->text('Pagina 1', 10, 10);

        $this->assertSame(2, $pdf->pageCount());
        $this->assertSame('Pagina 1', PdfText::of($pdf->output()));
    }

    public function test_png_logo_is_embedded_once_with_its_alpha_mask(): void
    {
        $png = $this->rgbaPng(4, 2);

        $pdf = new PdfDocument;
        $pdf->addPage();
        $this->assertTrue($pdf->image($png, 10, 10, 40, 20));
        $this->assertTrue($pdf->image($png, 60, 10, 40, 20));
        $file = $pdf->output();

        $this->assertSame(1, substr_count($file, '/Subtype /Image /Width 4 /Height 2 /BitsPerComponent 8 /Filter /FlateDecode /ColorSpace /DeviceRGB'));
        $this->assertStringContainsString('/SMask', $file);
        $this->assertFalse($pdf->image('geen png', 0, 0, 1, 1));
    }

    public function test_text_widths_wrap_and_cut_long_words(): void
    {
        $font = new PdfFont;
        $this->assertEqualsWithDelta(0.278 * 10, $font->width(' ', 10), 0.001);
        $this->assertGreaterThan($font->width('abc', 10), $font->width('abc', 10, true));
        $this->assertSame(['aaa bbb', 'ccc'], $font->wrap('aaa bbb ccc', $font->width('aaa bbb', 10), 10));
        $this->assertSame(['een', 'twee'], $font->wrap("een\ntwee", 500, 10));
        foreach ($font->wrap(str_repeat('w', 60), 50, 10) as $piece) {
            $this->assertLessThanOrEqual(50.0, $font->width($piece, 10));
        }
    }

    /** A PNG of one semi-transparent colour, built by hand (the test PHP may lack GD). */
    private function rgbaPng(int $width, int $height): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $rows = str_repeat("\x00".str_repeat("\xFF\x00\x00\x80", $width), $height);

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0)).$chunk('IDAT', (string) gzcompress($rows)).$chunk('IEND', '');
    }
}
