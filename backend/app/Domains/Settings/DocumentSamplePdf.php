<?php

namespace App\Domains\Settings;

/**
 * The sample page of Beheer > Documentopmaak: a quote with invented lines in the layout that is being edited, so the
 * header, colours, font and footer can be judged before saving. Holds no real data.
 */
final class DocumentSamplePdf
{
    private const array LINES = [
        ['Sproeier rotor met nozzle', '6', '14,50', '87,00'],
        ['PE-buis 25 mm (per meter)', '120', '1,85', '222,00'],
        ['Magneetventiel 24 V', '3', '28,00', '84,00'],
        ['Arbeid aanleg (uren)', '16', '55,00', '880,00'],
    ];

    public static function make(FramedDocument $document): string
    {
        $pdf = $document->pdf;
        $palette = $document->palette;
        $left = FramedDocument::MARGIN;
        $right = $document->rightEdge();
        $top = $document->newPage();

        $pdf->text('Voorbeeld offerte', $left, $top, 18, true, $palette['navy']);
        $top += 26;
        $pdf->text('Dit is een voorbeeld met verzonnen gegevens, om de opmaak te beoordelen.', $left, $top, 9, false, $palette['muted']);
        $top += 28;

        $pdf->rect($left, $top, $right - $left, 20, fill: $palette['greenSoft']);
        $pdf->text('Omschrijving', $left + 6, $top + 5, 9, true);
        $pdf->text('Aantal', $right - 190, $top + 5, 9, true, '#1d2733', 'right');
        $pdf->text('Prijs', $right - 110, $top + 5, 9, true, '#1d2733', 'right');
        $pdf->text('Totaal', $right - 6, $top + 5, 9, true, '#1d2733', 'right');
        $top += 28;
        foreach (self::LINES as [$name, $quantity, $price, $total]) {
            $pdf->text($name, $left + 6, $top, 10);
            $pdf->text($quantity, $right - 190, $top, 10, false, '#1d2733', 'right');
            $pdf->text($price, $right - 110, $top, 10, false, '#1d2733', 'right');
            $pdf->text($total, $right - 6, $top, 10, false, '#1d2733', 'right');
            $top += 8;
            $pdf->line($left, $top + 8, $right, $top + 8, $palette['line']);
            $top += 14;
        }
        $top += 6;
        $pdf->text('Totaal excl. btw', $right - 110, $top, 10, false, '#1d2733', 'right');
        $pdf->text('1.273,00', $right - 6, $top, 10, false, '#1d2733', 'right');
        $top += 16;
        $pdf->text('Btw 21%', $right - 110, $top, 10, false, '#1d2733', 'right');
        $pdf->text('267,33', $right - 6, $top, 10, false, '#1d2733', 'right');
        $top += 18;
        $pdf->text('Totaal incl. btw', $right - 110, $top, 11, true, $palette['navy'], 'right');
        $pdf->text('1.540,33', $right - 6, $top, 11, true, $palette['navy'], 'right');

        return $document->output();
    }
}
