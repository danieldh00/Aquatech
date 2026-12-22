<?php

namespace Tests\Unit;

use App\Domains\Articles\Labels\LabelPdf;
use PHPUnit\Framework\TestCase;

/**
 * The QR code on a label (Melding: TAK-0341): drawn as squares, and refused where a phone camera could not read it.
 */
final class LabelPdfQrTest extends TestCase
{
    /** @return array{key: string, name: string, width_mm: float, height_mm: float, barcode: string, show_name: bool, show_code: bool, show_price: bool, price: string} */
    private function template(float $height = 32.0, string $barcode = 'auto'): array
    {
        return ['key' => 'k', 'name' => 'Klein', 'width_mm' => 57.0, 'height_mm' => $height, 'barcode' => $barcode, 'show_name' => true, 'show_code' => true, 'show_price' => true, 'price' => 'incl'];
    }

    /** @return array{code: string, name: string, ean: string|null, sale_price_cents: int|null, vat_rate: int} */
    private function article(?string $ean = '4006381333931'): array
    {
        return ['code' => 'KBI.20', 'name' => 'Koppeling binnendraad 20', 'ean' => $ean, 'sale_price_cents' => 1250, 'vat_rate' => 21];
    }

    public function test_a_qr_label_is_one_page_on_the_label_size(): void
    {
        $result = LabelPdf::build($this->template(), [['article' => $this->article(), 'qty' => 1]]);

        $this->assertSame(1, $result['count'] ?? null);
        $pdf = $result['pdf'] ?? '';
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('/MediaBox [0 0 161.57 90.71]', $pdf);
    }

    public function test_a_label_too_low_for_a_readable_qr_code_is_refused(): void
    {
        $result = LabelPdf::build($this->template(15.0), [['article' => $this->article(), 'qty' => 1]]);

        $this->assertArrayNotHasKey('pdf', $result);
        $this->assertStringContainsString('te laag', $result['problems'][0] ?? '');
    }
}
