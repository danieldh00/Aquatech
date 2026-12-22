<?php

namespace App\Domains\Articles\Labels;

use App\Support\Pdf\PdfDocument;

/**
 * The labels as one PDF, one label per page on the size of the label (ADR 0111), so a label printer prints it through the
 * normal print dialog, without ZPL or a driver of its own. Layout rules as in hub/backend/src/artikelen/labels.js:
 * name (two lines at most), code and price, and the barcode with its digits under it. Lengths are in points.
 *
 * @phpstan-import-type Template from LabelTemplates
 *
 * @phpstan-type LabelArticle array{code: string, name: string, ean: string|null, sale_price_cents: int|null, vat_rate: int}
 */
final class LabelPdf
{
    public const float POINTS_PER_MM = 72 / 25.4;

    /** Narrowest bar a normal label printer (203 dpi) and scanner can still handle, in mm. */
    public const float MIN_MODULE_MM = 0.19;

    private const float MAX_MODULE_MM = 0.5;

    /** White space left and right of the code, in modules. */
    private const int QUIET_MODULES = 10;

    /** White border around a QR code, in squares (the standard asks for four). */
    private const int QR_QUIET = 4;

    /** Smallest square of a QR code, in mm: two dots of a 203 dpi printer (a whole number of dots keeps the edges sharp). */
    private const float MIN_QR_MODULE_MM = 0.25;

    /** Biggest square of a QR code, in mm (a bigger label gets more white, not a clumsy code). */
    private const float MAX_QR_MODULE_MM = 0.7;

    /** Lowest barcode a scanner still reads reliably (about 3 mm), in points. */
    private const float MIN_BAR_HEIGHT = 8;

    private const string BLACK = '#000000';

    /**
     * The PDF, or the reasons why not every label can be printed (nothing is printed then).
     *
     * @param  Template  $template
     * @param  list<array{article: LabelArticle, qty: int}>  $entries
     * @return array{pdf?: string, count?: int, problems?: list<string>}
     */
    public static function build(array $template, array $entries): array
    {
        $problems = [];
        $prepared = [];
        foreach ($entries as $entry) {
            $article = $entry['article'];
            $code = Barcode::forArticle($article['ean'], $article['code'], $template['barcode']);
            if ($code === null) {
                $problems[] = $article['code'].': '.($template['barcode'] === 'ean' ? 'geen geldige EAN' : 'code niet te coderen');
            } elseif (! self::fits($template, $code)) {
                $problems[] = $article['code'].': de code is te lang voor een etiket van '.self::mm($template['width_mm']).' mm breed';
            } elseif (self::layout($template, $article, new PdfDocument)['bar_height'] < self::minHeight($code)) {
                $problems[] = $article['code'].': het etiket van '.self::mm($template['height_mm']).' mm hoog is te laag voor de tekst en de code; kies een hoger etiket of laat de omschrijving of prijs weg';
            } else {
                $prepared[] = ['article' => $article, 'qty' => $entry['qty'], 'code' => $code];
            }
        }
        if ($problems !== []) {
            return ['problems' => $problems];
        }

        $pdf = new PdfDocument('Etiketten', 'AquaTech', false, $template['width_mm'] * self::POINTS_PER_MM, $template['height_mm'] * self::POINTS_PER_MM);
        $count = 0;
        foreach ($prepared as $entry) {
            for ($copy = 0; $copy < $entry['qty']; $copy++) {
                $pdf->addPage();
                self::draw($pdf, $template, $entry['article'], $entry['code']);
                $count++;
            }
        }

        return ['pdf' => $pdf->output(), 'count' => $count];
    }

    /**
     * Whether the code is wide enough on this label to scan: the narrowest bar is at least MIN_MODULE_MM (a barcode) or the narrowest square MIN_QR_MODULE_MM (a QR code).
     *
     * @param  Template  $template
     * @param  array{type: string, text: string, modules: string, matrix: list<list<bool>>}  $code
     */
    public static function fits(array $template, array $code): bool
    {
        $qr = $code['type'] === 'qr';
        $units = $qr ? count($code['matrix']) + 2 * self::QR_QUIET : strlen($code['modules']) + 2 * self::QUIET_MODULES;

        return ($template['width_mm'] - 4) / $units >= ($qr ? self::MIN_QR_MODULE_MM : self::MIN_MODULE_MM);
    }

    /**
     * Lowest room for the code, in points: a barcode 3 mm high, a QR code as high as its squares at MIN_QR_MODULE_MM.
     *
     * @param  array{type: string, text: string, modules: string, matrix: list<list<bool>>}  $code
     */
    private static function minHeight(array $code): float
    {
        return $code['type'] === 'qr'
            ? (count($code['matrix']) + 2 * self::QR_QUIET) * self::MIN_QR_MODULE_MM * self::POINTS_PER_MM
            : self::MIN_BAR_HEIGHT;
    }

    /**
     * @param  Template  $template
     * @param  LabelArticle  $article
     * @param  array{type: string, text: string, modules: string, matrix: list<list<bool>>}  $code
     */
    private static function draw(PdfDocument $pdf, array $template, array $article, array $code): void
    {
        $width = $template['width_mm'] * self::POINTS_PER_MM;
        $margin = 2 * self::POINTS_PER_MM;
        $inner = $width - 2 * $margin;
        $layout = self::layout($template, $article, $pdf);

        $top = $margin;
        foreach ($layout['name_lines'] as $line) {
            $pdf->text($line, $margin, $top, $layout['name_size'], true, self::BLACK);
            $top += $layout['name_size'] * 1.15;
        }
        if ($template['show_code'] && $article['code'] !== '') {
            $pdf->text($article['code'], $margin, $layout['line_top'], $layout['small_size'], false, self::BLACK);
        }
        if ($layout['price'] !== '') {
            $pdf->text($layout['price'], $width - $margin, $layout['line_top'], $layout['small_size'] + 1, true, self::BLACK, 'right');
        }

        if ($code['type'] === 'qr') {
            self::drawQr($pdf, $code['matrix'], $width, $inner, $layout['bar_top'], $layout['bar_height']);
        } else {
            self::drawBars($pdf, $code['modules'], $width, $inner, $layout['bar_top'], $layout['bar_height']);
        }
        $pdf->text($code['text'], $width / 2, $layout['bar_top'] + $layout['bar_height'] + 0.5, $layout['digits_size'], false, self::BLACK, 'center');
    }

    /** The 1D barcode: black bars, as wide as fits, in the middle. */
    private static function drawBars(PdfDocument $pdf, string $codeModules, float $width, float $inner, float $top, float $height): void
    {
        $modules = strlen($codeModules) + 2 * self::QUIET_MODULES;
        $moduleWidth = min(self::MAX_MODULE_MM * self::POINTS_PER_MM, $inner / $modules);
        $left = ($width - $moduleWidth * strlen($codeModules)) / 2;
        foreach (Barcode::bars($codeModules) as $bar) {
            $pdf->rect($left + $bar['start'] * $moduleWidth, $top, $bar['width'] * $moduleWidth, $height, fill: self::BLACK);
        }
    }

    /**
     * The QR code: dark squares (a row of touching squares is one rectangle), in the middle of the room for the code
     * with the white border inside that room.
     *
     * @param  list<list<bool>>  $matrix
     */
    private static function drawQr(PdfDocument $pdf, array $matrix, float $width, float $inner, float $top, float $height): void
    {
        $size = count($matrix);
        $square = min(self::MAX_QR_MODULE_MM * self::POINTS_PER_MM, $height / ($size + 2 * self::QR_QUIET), $inner / ($size + 2 * self::QR_QUIET));
        $left = ($width - $square * $size) / 2;
        $first = $top + ($height - $square * $size) / 2;
        foreach ($matrix as $y => $row) {
            $start = null;
            foreach ([...$row, false] as $x => $dark) {
                if ($dark && $start === null) {
                    $start = $x;
                } elseif (! $dark && $start !== null) {
                    $pdf->rect($left + $start * $square, $first + $y * $square, ($x - $start) * $square, $square, fill: self::BLACK);
                    $start = null;
                }
            }
        }
    }

    /**
     * The layout of one label: font sizes, the lines of the name, the price text and the height left for the barcode.
     *
     * @param  Template  $template
     * @param  LabelArticle  $article
     * @return array{name_size: float, small_size: float, name_lines: list<string>, price: string, line_top: float, bar_top: float, bar_height: float, digits_size: float}
     */
    private static function layout(array $template, array $article, PdfDocument $pdf): array
    {
        $margin = 2 * self::POINTS_PER_MM;
        $height = $template['height_mm'] * self::POINTS_PER_MM;
        $inner = $template['width_mm'] * self::POINTS_PER_MM - 2 * $margin;
        // The letters grow with the label but stay readable on a small one.
        $nameSize = min(11.0, max(6.5, $height / 11));
        $smallSize = max(6.0, $nameSize - 1.5);
        $top = $margin;
        $nameLines = [];
        if ($template['show_name'] && $article['name'] !== '') {
            $nameLines = array_slice($pdf->wrap($article['name'], $inner, $nameSize, true), 0, 2);
            $top += count($nameLines) * $nameSize * 1.15 + 0.5;
        }
        $price = $template['show_price'] ? self::priceText($template, $article) : '';
        $lineTop = $top;
        if (($template['show_code'] && $article['code'] !== '') || $price !== '') {
            $top += ($smallSize + 1) * 1.2;
        }
        $digitsSize = max(6.0, min(8.0, $height / 14));
        $barTop = $top + 1;

        return [
            'name_size' => $nameSize, 'small_size' => $smallSize, 'name_lines' => $nameLines, 'price' => $price, 'line_top' => $lineTop,
            'bar_top' => $barTop, 'bar_height' => $height - $margin - $digitsSize * 1.1 - $barTop, 'digits_size' => $digitsSize,
        ];
    }

    /**
     * The price on the label: including VAT (rounded to a cent) or "excl. btw". Empty without a sale price.
     *
     * @param  Template  $template
     * @param  LabelArticle  $article
     */
    private static function priceText(array $template, array $article): string
    {
        $cents = $article['sale_price_cents'];
        if ($cents === null) {
            return '';
        }
        if ($template['price'] === 'excl') {
            return self::euro($cents).' excl. btw';
        }

        return self::euro((int) round($cents * (100 + $article['vat_rate']) / 100));
    }

    private static function euro(int $cents): string
    {
        return '€ '.number_format($cents / 100, 2, ',', '');
    }

    /** A size without a useless decimal (57 not 57.0, 57.5 stays). */
    private static function mm(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, ',', ''), '0'), ',');
    }
}
