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
            } elseif (! self::fits($template, $code['modules'])) {
                $problems[] = $article['code'].': de code is te lang voor een etiket van '.self::mm($template['width_mm']).' mm breed';
            } elseif (self::layout($template, $article, new PdfDocument)['bar_height'] < self::MIN_BAR_HEIGHT) {
                $problems[] = $article['code'].': het etiket van '.self::mm($template['height_mm']).' mm hoog is te laag voor de tekst en de streepjescode; kies een hoger etiket of laat de omschrijving of prijs weg';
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
     * Whether the code is wide enough on this label to scan: the narrowest bar is at least MIN_MODULE_MM.
     *
     * @param  Template  $template
     */
    public static function fits(array $template, string $modules): bool
    {
        return ($template['width_mm'] - 4) / (strlen($modules) + 2 * self::QUIET_MODULES) >= self::MIN_MODULE_MM;
    }

    /**
     * @param  Template  $template
     * @param  LabelArticle  $article
     * @param  array{type: string, text: string, modules: string}  $code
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

        $modules = strlen($code['modules']) + 2 * self::QUIET_MODULES;
        $moduleWidth = min(self::MAX_MODULE_MM * self::POINTS_PER_MM, $inner / $modules);
        $left = ($width - $moduleWidth * strlen($code['modules'])) / 2;
        foreach (Barcode::bars($code['modules']) as $bar) {
            $pdf->rect($left + $bar['start'] * $moduleWidth, $layout['bar_top'], $bar['width'] * $moduleWidth, $layout['bar_height'], fill: self::BLACK);
        }
        $pdf->text($code['text'], $width / 2, $layout['bar_top'] + $layout['bar_height'] + 0.5, $layout['digits_size'], false, self::BLACK, 'center');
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
